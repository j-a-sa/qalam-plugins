<?php

namespace QalamSections\Faq\Resources;

use App\Filament\Concerns\InAdminHub;
use BackedEnum;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use QalamSections\Faq\Resources\Pages\CreateFaq;
use QalamSections\Faq\Resources\Pages\EditFaq;
use QalamSections\Faq\Resources\Pages\ListFaqs;
use QalamSections\Faq\Faq;
use UnitEnum;

class FaqResource extends Resource
{
    use InAdminHub;

    protected static ?string $model = Faq::class;

    protected static ?string $slug = 'qalam-faq';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-question-mark-circle';

    protected static ?int $navigationSort = 31;

    public static function getNavigationGroup(): string|UnitEnum|null
    {
        return __('admin.nav.content');
    }

    public static function getNavigationLabel(): string
    {
        return __('qalam-sections::faq.title');
    }

    public static function getModelLabel(): string
    {
        return __('qalam-sections::faq.question');
    }

    public static function getPluralModelLabel(): string
    {
        return __('qalam-sections::faq.title');
    }

    public static function canViewAny(): bool
    {
        return auth()->user()?->can('pages.manage') ?? false;
    }

    public static function form(Schema $schema): Schema
    {
        $t = fn (string $key) => __('qalam-sections::faq.'.$key);

        return $schema->components([
            TextInput::make('group')->label($t('group'))->helperText($t('group_help'))->default('general')->required()->maxLength(80)
                ->datalist(fn () => array_values(Faq::groups())),
            Select::make('locale')->label($t('language'))->options(collect(config('qalam.locales'))->map(fn ($l) => $l['name'])->all())->default(app()->getLocale())->required()->native(false),
            TextInput::make('question')->label($t('question'))->required()->maxLength(500)->columnSpanFull(),
            Textarea::make('answer')->label($t('answer'))->required()->rows(5)->maxLength(5000)->columnSpanFull(),
            TextInput::make('sort')->label($t('sort'))->numeric()->default(0),
            Toggle::make('is_active')->label($t('active'))->default(true)->inline(false),
        ]);
    }

    public static function table(Table $table): Table
    {
        $t = fn (string $key) => __('qalam-sections::faq.'.$key);

        return $table
            ->reorderable('sort')
            ->defaultSort('sort')
            ->columns([
                TextColumn::make('question')->label($t('question'))->searchable()->limit(70),
                TextColumn::make('group')->label($t('group'))->badge(),
                TextColumn::make('locale')->label($t('language'))->badge(),
                IconColumn::make('is_active')->label($t('active'))->boolean(),
            ])
            ->filters([
                SelectFilter::make('group')->label($t('group'))->options(fn () => Faq::groups()),
            ])
            ->recordActions([EditAction::make()])
            ->toolbarActions([DeleteBulkAction::make()]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListFaqs::route('/'),
            'create' => CreateFaq::route('/create'),
            'edit' => EditFaq::route('/{record}/edit'),
        ];
    }
}
