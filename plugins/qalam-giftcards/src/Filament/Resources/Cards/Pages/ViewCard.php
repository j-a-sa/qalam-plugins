<?php

namespace QalamGiftcards\Filament\Resources\Cards\Pages;

use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Pages\ViewRecord;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use QalamGiftcards\Filament\Resources\Cards\CardResource;
use QalamGiftcards\Models\Card;
use QalamStore\Support\Money;

class ViewCard extends ViewRecord
{
    protected static string $resource = CardResource::class;

    public function infolist(Schema $schema): Schema
    {
        $t = fn (string $key) => __('qalam-giftcards::messages.'.$key);

        return $schema->components([
            Section::make()->columns(3)->columnSpanFull()->schema([
                TextEntry::make('last4')->label($t('card'))->formatStateUsing(fn ($state, Card $record) => $record->masked()),
                TextEntry::make('kind')->label($t('kind'))->formatStateUsing(fn (string $state) => $t('kind_'.$state)),
                TextEntry::make('balance')->label($t('balance'))->formatStateUsing(fn ($state) => Money::format((int) $state)),
                TextEntry::make('email')->label($t('email'))->placeholder('—'),
                TextEntry::make('recipient_name')->label($t('to_name'))->placeholder('—'),
                TextEntry::make('sender_name')->label($t('from_name'))->placeholder('—'),
                TextEntry::make('initial')->label($t('initial'))->formatStateUsing(fn ($state) => Money::format((int) $state)),
                TextEntry::make('expires_at')->label($t('expires'))->date()->placeholder('—'),
                TextEntry::make('order_id')->label($t('order'))->placeholder('—')->formatStateUsing(fn ($state) => \QalamStore\Models\Order::query()->whereKey($state)->value('number')),
                TextEntry::make('message')->label($t('gift_message'))->placeholder('—')->columnSpanFull(),
            ]),
        ]);
    }
}
