<?php

namespace QalamMemberships\Filament\Resources\Rules;

use App\Models\Post;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use QalamMemberships\Filament\Resources\Members\MemberResource;
use QalamMemberships\Filament\Resources\Rules\Pages\CreateRule;
use QalamMemberships\Filament\Resources\Rules\Pages\EditRule;
use QalamMemberships\Filament\Resources\Rules\Pages\ListRules;
use QalamMemberships\Models\Plan;
use QalamMemberships\Models\Rule;
use UnitEnum;

class RuleResource extends Resource
{
    protected static ?string $model = Rule::class;

    protected static ?string $slug = 'qalam-memberships/protected';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-lock-closed';

    protected static ?int $navigationSort = 62;

    public static function getNavigationGroup(): string|UnitEnum|null
    {
        return __('admin.nav.memberships');
    }

    public static function getNavigationLabel(): string
    {
        return __('qalam-memberships::messages.protected');
    }

    public static function getModelLabel(): string
    {
        return __('qalam-memberships::messages.protected_item');
    }

    public static function getPluralModelLabel(): string
    {
        return __('qalam-memberships::messages.protected');
    }

    public static function canViewAny(): bool
    {
        return MemberResource::canViewAny();
    }

    public static function form(Schema $schema): Schema
    {
        $t = fn (string $key) => __('qalam-memberships::messages.'.$key);

        return $schema->components([
            Select::make('post_id')->label($t('content'))->required()->searchable()->unique(ignoreRecord: true)
                ->getSearchResultsUsing(fn (string $search) => Post::query()->whereIn('type', [Post::TYPE_POST, Post::TYPE_PAGE])->where('title', 'like', '%'.addcslashes($search, '%_\\').'%')->limit(30)->pluck('title', 'id')->all())
                ->getOptionLabelUsing(fn ($value) => Post::query()->find($value)?->title),
            Select::make('plan_ids')->label($t('allowed_plans'))->helperText($t('allowed_help'))->multiple()->options(fn () => Plan::query()->orderBy('sort')->pluck('name', 'id')->all()),
        ]);
    }

    public static function table(Table $table): Table
    {
        $t = fn (string $key) => __('qalam-memberships::messages.'.$key);

        return $table
            ->columns([
                TextColumn::make('post.title')->label($t('content'))->searchable()->weight('bold'),
                TextColumn::make('plan_ids')->label($t('allowed_plans'))
                    ->state(fn (Rule $r) => $r->plan_ids ? Plan::query()->whereKey($r->plan_ids)->pluck('name')->implode('، ') : $t('any_member')),
            ])
            ->recordActions([EditAction::make(), DeleteAction::make()]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListRules::route('/'),
            'create' => CreateRule::route('/create'),
            'edit' => EditRule::route('/{record}/edit'),
        ];
    }
}
