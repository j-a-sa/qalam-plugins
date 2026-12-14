<?php

namespace QalamStore\Filament\Resources\GiftCards\RelationManagers;

use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use QalamStore\Support\Money;

class EntriesRelationManager extends RelationManager
{
    protected static string $relationship = 'entries';

    public static function getTitle(Model $ownerRecord, string $pageClass): string
    {
        return __('qalam-store::giftcards.history');
    }

    public function isReadOnly(): bool
    {
        return true;
    }

    public function table(Table $table): Table
    {
        $t = fn (string $key) => __('qalam-store::giftcards.'.$key);

        return $table
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('created_at')->label($t('date'))->dateTime(),
                TextColumn::make('type')->label($t('type'))->badge()->formatStateUsing(fn (string $state) => $t('type_'.$state)),
                TextColumn::make('amount')->label($t('amount'))->formatStateUsing(fn ($state) => ((int) $state > 0 ? '+ ' : ((int) $state < 0 ? '− ' : '')).Money::format(abs((int) $state)))
                    ->color(fn ($state) => (int) $state < 0 ? 'danger' : 'success'),
                TextColumn::make('balance_after')->label($t('balance'))->formatStateUsing(fn ($state) => Money::format((int) $state)),
                TextColumn::make('note')->label($t('note'))->placeholder('—')->wrap(),
            ]);
    }
}
