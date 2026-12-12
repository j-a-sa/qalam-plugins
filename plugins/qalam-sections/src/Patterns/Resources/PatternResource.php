<?php

namespace QalamSections\Patterns\Resources;

use App\Filament\Concerns\InAdminHub;
use App\Filament\Resources\Posts\BlockPicker;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\RichEditor;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use QalamSections\Patterns\Pattern;
use QalamSections\Patterns\Resources\Pages\CreatePattern;
use QalamSections\Patterns\Resources\Pages\EditPattern;
use QalamSections\Patterns\Resources\Pages\ListPatterns;
use UnitEnum;

class PatternResource extends Resource
{
    use InAdminHub;

    protected static ?string $model = Pattern::class;

    protected static ?string $slug = 'qalam-saved-sections';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-squares-plus';

    protected static ?int $navigationSort = 32;

    public static function getNavigationGroup(): string|UnitEnum|null
    {
        return __('admin.nav.content');
    }

    public static function getNavigationLabel(): string
    {
        return __('qalam-sections::patterns.title');
    }

    public static function getModelLabel(): string
    {
        return __('qalam-sections::patterns.singular');
    }

    public static function getPluralModelLabel(): string
    {
        return __('qalam-sections::patterns.title');
    }

    public static function canViewAny(): bool
    {
        return auth()->user()?->can('pages.manage') ?? false;
    }

    public static function form(Schema $schema): Schema
    {
        $t = fn (string $key) => __('qalam-sections::patterns.'.$key);

        return $schema->components([
            TextInput::make('name')->label($t('name'))->helperText($t('name_help'))->required()->maxLength(120)->columnSpanFull(),
            Toggle::make('is_template')->label(__('qalam-sections::site.is_template'))->helperText(__('qalam-sections::site.is_template_help'))->columnSpanFull(),
            BlockPicker::apply(RichEditor::make('content'))
                ->label($t('content'))
                ->json()
                ->required()
                ->fileAttachmentsDisk('uploads')
                ->fileAttachmentsDirectory('editor/'.now()->format('Y/m'))
                ->fileAttachmentsVisibility('public')
                ->toolbarButtons([
                    ['bold', 'italic', 'underline', 'strike', 'link', 'highlight'],
                    ['h2', 'h3', 'h4'],
                    ['alignStart', 'alignCenter', 'alignEnd'],
                    ['blockquote', 'codeBlock', 'bulletList', 'orderedList', 'horizontalRule'],
                    ['customBlocks', 'table', 'attachFiles', 'details', 'grid'],
                    ['undo', 'redo'],
                ])
                ->columnSpanFull(),
        ]);
    }

    public static function table(Table $table): Table
    {
        $t = fn (string $key) => __('qalam-sections::patterns.'.$key);

        return $table
            ->defaultSort('name')
            ->columns([
                TextColumn::make('name')->label($t('name'))->searchable()->sortable(),
                IconColumn::make('is_template')->label(__('qalam-sections::site.template'))->boolean()->sortable(),
                TextColumn::make('updated_at')->label($t('updated'))->since()->sortable(),
            ])
            ->recordActions([EditAction::make(), DeleteAction::make()])
            ->toolbarActions([DeleteBulkAction::make()]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListPatterns::route('/'),
            'create' => CreatePattern::route('/create'),
            'edit' => EditPattern::route('/{record}/edit'),
        ];
    }
}
