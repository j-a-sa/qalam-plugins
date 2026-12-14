<?php

namespace QalamStore\Filament\Resources\Loyalty;

use BackedEnum;
use Filament\Resources\Resource;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use QalamStore\Filament\Resources\Loyalty\Pages\ListEntries;
use QalamStore\Loyalty\Entry;
use UnitEnum;

class EntryResource extends Resource
{
    public const TYPES = ['earn', 'redeem', 'refund', 'reverse', 'referral', 'adjust'];

    protected static ?string $model = Entry::class;

    protected static ?string $slug = 'qalam-store-loyalty';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-sparkles';

    protected static ?int $navigationSort = 37;

    public static function getNavigationGroup(): string|UnitEnum|null
    {
        return __('admin.nav.sales');
    }

    public static function getNavigationLabel(): string
    {
        return __('qalam-store::loyalty.nav');
    }

    public static function getModelLabel(): string
    {
        return __('qalam-store::loyalty.entry');
    }

    public static function getPluralModelLabel(): string
    {
        return __('qalam-store::loyalty.nav');
    }

    public static function canViewAny(): bool
    {
        return \QalamStore\Loyalty\Feature::enabled() && (auth()->user()?->can('sales.manage') ?? false);
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function canEdit($record): bool
    {
        return false;
    }

    public static function canDelete($record): bool
    {
        return false;
    }

    public static function table(Table $table): Table
    {
        $t = fn (string $key) => __('qalam-store::loyalty.'.$key);

        return $table
            ->modifyQueryUsing(fn ($query) => $query->with('member'))
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('created_at')->label($t('date'))->dateTime()->sortable(),
                TextColumn::make('member.name')->label($t('member'))->description(fn (Entry $r) => $r->member?->email)->searchable(['name', 'email']),
                TextColumn::make('type')->label($t('type'))->badge()->formatStateUsing(fn (string $state) => $t('type_'.$state))
                    ->color(fn (string $state) => match ($state) { 'earn', 'referral', 'refund' => 'success', 'redeem', 'reverse' => 'warning', default => 'gray' }),
                TextColumn::make('points')->label($t('points'))->formatStateUsing(fn ($state) => ((int) $state > 0 ? '+' : '−').number_format(abs((int) $state)))
                    ->color(fn ($state) => (int) $state < 0 ? 'danger' : 'success')->sortable(),
                TextColumn::make('balance_after')->label($t('balance'))->numeric(),
                TextColumn::make('order_id')->label($t('order'))->placeholder('—')->formatStateUsing(fn ($state) => \QalamStore\Models\Order::query()->whereKey($state)->value('number')),
                TextColumn::make('note')->label($t('note'))->placeholder('—')->wrap()->toggleable(),
            ])
            ->filters([SelectFilter::make('type')->label($t('type'))->options(collect(self::TYPES)->mapWithKeys(fn ($type) => [$type => $t('type_'.$type)])->all())]);
    }

    public static function getPages(): array
    {
        return ['index' => ListEntries::route('/')];
    }
}
