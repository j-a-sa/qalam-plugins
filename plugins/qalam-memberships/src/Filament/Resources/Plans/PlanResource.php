<?php

namespace QalamMemberships\Filament\Resources\Plans;

use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use QalamMemberships\Filament\Resources\Members\MemberResource;
use QalamMemberships\Filament\Resources\Plans\Pages\CreatePlan;
use QalamMemberships\Filament\Resources\Plans\Pages\EditPlan;
use QalamMemberships\Filament\Resources\Plans\Pages\ListPlans;
use QalamMemberships\Models\Plan;
use UnitEnum;

class PlanResource extends Resource
{
    protected static ?string $model = Plan::class;

    protected static ?string $slug = 'qalam-memberships/plans';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-identification';

    protected static ?int $navigationSort = 61;

    public static function getNavigationGroup(): string|UnitEnum|null
    {
        return __('admin.nav.memberships');
    }

    public static function getNavigationLabel(): string
    {
        return __('qalam-memberships::messages.plans');
    }

    public static function getModelLabel(): string
    {
        return __('qalam-memberships::messages.plan');
    }

    public static function getPluralModelLabel(): string
    {
        return __('qalam-memberships::messages.plans');
    }

    public static function canViewAny(): bool
    {
        return MemberResource::canViewAny();
    }

    public static function form(Schema $schema): Schema
    {
        $t = fn (string $key) => __('qalam-memberships::messages.'.$key);

        return $schema->components([
            Section::make()->columns(2)->columnSpanFull()->schema([
                TextInput::make('name')->label($t('plan_name'))->required()->maxLength(120),
                TextInput::make('slug')->label($t('slug'))->maxLength(120)->extraInputAttributes(['dir' => 'ltr']),
                Toggle::make('is_free')->label($t('is_free'))->default(true)->live(),
                TextInput::make('price')->label($t('price'))->helperText($t('price_help'))->maxLength(60)->visible(fn (Get $get) => ! $get('is_free')),
                TextInput::make('duration_days')->label($t('duration_days'))->helperText($t('duration_help'))->numeric()->minValue(1),
                TextInput::make('summary')->label($t('summary'))->maxLength(300)->columnSpanFull(),
                Repeater::make('features')->label($t('features'))->simple(TextInput::make('text')->maxLength(160))->columnSpanFull(),
                Toggle::make('is_active')->label($t('active'))->default(true),
                Toggle::make('is_featured')->label($t('featured')),
                TextInput::make('sort')->label($t('sort'))->numeric()->default(0),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        $t = fn (string $key) => __('qalam-memberships::messages.'.$key);

        return $table
            ->reorderable('sort')
            ->defaultSort('sort')
            ->columns([
                TextColumn::make('name')->label($t('plan_name'))->weight('bold'),
                TextColumn::make('price')->label($t('price'))->state(fn (Plan $r) => $r->is_free ? $t('free') : $r->price),
                TextColumn::make('duration_days')->label($t('duration_days'))->placeholder($t('lifetime')),
                TextColumn::make('members_count')->label($t('members'))->counts('members'),
                IconColumn::make('is_active')->label($t('active'))->boolean(),
            ])
            ->recordActions([EditAction::make()]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListPlans::route('/'),
            'create' => CreatePlan::route('/create'),
            'edit' => EditPlan::route('/{record}/edit'),
        ];
    }
}
