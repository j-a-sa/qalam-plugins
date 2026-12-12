<?php

namespace QalamStore\Filament\Resources\Reviews;

use App\Filament\Concerns\HasFeatureToggle;
use App\Filament\Support\AdminHubs;
use App\Plugins\PluginManager;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\BulkAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Resources\Resource;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Support\Collection;
use QalamStore\Filament\Resources\Orders\OrderResource;
use QalamStore\Filament\Resources\Reviews\Pages\ListReviews;
use QalamStore\Models\Review;
use UnitEnum;

class ReviewResource extends Resource
{
    use HasFeatureToggle;

    protected static ?string $model = Review::class;

    protected static ?string $slug = 'qalam-store/reviews';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-star';

    protected static ?int $navigationSort = 56;

    public static function getNavigationGroup(): string|UnitEnum|null
    {
        return OrderResource::salesGroup();
    }

    public static function getNavigationLabel(): string
    {
        return __('qalam-store::messages.review_resources');
    }

    public static function getModelLabel(): string
    {
        return __('qalam-store::messages.review_resource');
    }

    public static function getPluralModelLabel(): string
    {
        return __('qalam-store::messages.review_resources');
    }

    public static function getNavigationBadge(): ?string
    {
        $pending = Review::query()->where('is_approved', false)->count();

        return $pending > 0 ? (string) $pending : null;
    }

    public static function canViewAny(): bool
    {
        return auth()->user()?->can('sales.manage') ?? false;
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function table(Table $table): Table
    {
        $t = fn (string $key) => __('qalam-store::messages.'.$key);

        return $table
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('product.name')->label($t('product'))->searchable()->limit(40),
                TextColumn::make('name')->label($t('customer'))->description(fn (Review $r) => $r->order?->number),
                TextColumn::make('rating')->label($t('customer_rating'))->formatStateUsing(fn ($state) => str_repeat('★', (int) $state).str_repeat('☆', 5 - (int) $state))->sortable(),
                TextColumn::make('body')->label($t('review_body'))->limit(80)->wrap(),
                IconColumn::make('is_approved')->label($t('approved'))->boolean(),
                TextColumn::make('created_at')->since()->sortable(),
            ])
            ->filters([TernaryFilter::make('is_approved')->label($t('approved'))])
            ->recordActions([
                Action::make('approve')->label($t('approve'))->icon('heroicon-o-check')->color('success')
                    ->visible(fn (Review $r) => ! $r->is_approved)->action(fn (Review $r) => $r->update(['is_approved' => true])),
                Action::make('unapprove')->label($t('unapprove'))->icon('heroicon-o-eye-slash')
                    ->visible(fn (Review $r) => $r->is_approved)->action(fn (Review $r) => $r->update(['is_approved' => false])),
                DeleteAction::make(),
            ])
            ->toolbarActions([
                BulkAction::make('approveSelected')->label($t('approve'))->icon('heroicon-o-check')
                    ->action(fn (Collection $records) => $records->each(fn (Review $r) => $r->update(['is_approved' => true]))),
                DeleteBulkAction::make(),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ListReviews::route('/')];
    }

    public static function featureIsOn(): bool
    {
        return (bool) app(PluginManager::class)->instance('qalam-store')?->setting('reviews_enabled', true);
    }

    public static function featureSettingsUrl(): ?string
    {
        return AdminHubs::pluginSettingsUrl('qalam-store');
    }
}
