<?php

namespace QalamPortfolio\Filament\Resources\Projects;

use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use App\Plugins\PluginManager;
use QalamPortfolio\Filament\Resources\Projects\Pages\CreateProject;
use QalamPortfolio\Filament\Resources\Projects\Pages\EditProject;
use QalamPortfolio\Filament\Resources\Projects\Pages\ListProjects;
use QalamPortfolio\Models\Project;
use UnitEnum;

class ProjectResource extends Resource
{
    protected static ?string $model = Project::class;

    protected static ?string $slug = 'qalam-portfolio';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-briefcase';

    protected static ?int $navigationSort = 35;

    public static function getNavigationGroup(): string|UnitEnum|null
    {
        return __('admin.nav.content');
    }

    public static function getNavigationLabel(): string
    {
        return __('qalam-portfolio::messages.projects');
    }

    public static function getModelLabel(): string
    {
        return __('qalam-portfolio::messages.project');
    }

    public static function getPluralModelLabel(): string
    {
        return __('qalam-portfolio::messages.projects');
    }

    public static function canViewAny(): bool
    {
        return auth()->user()?->can('pages.manage') ?? false;
    }

    public static function form(Schema $schema): Schema
    {
        $t = fn (string $key) => __('qalam-portfolio::messages.'.$key);

        return $schema->components([
            Section::make()->columns(2)->columnSpanFull()->schema([
                TextInput::make('title')->label($t('project_title'))->required()->maxLength(200),
                TextInput::make('slug')->label($t('slug'))->maxLength(200)->extraInputAttributes(['dir' => 'ltr']),
                TextInput::make('category')->label($t('category'))->maxLength(80)->datalist(fn () => Project::categories()),
                Select::make('locale')->label($t('language'))->options(collect(config('qalam.locales'))->map(fn ($l) => $l['name'])->all())->default(app()->getLocale())->required()->native(false),
                TextInput::make('client')->label($t('client'))->maxLength(160),
                TextInput::make('year')->label($t('year'))->maxLength(10),
                TextInput::make('link')->label($t('link'))->url()->maxLength(255)->extraInputAttributes(['dir' => 'ltr'])->columnSpanFull(),
                Textarea::make('summary')->label($t('summary'))->rows(2)->maxLength(300)->columnSpanFull(),
                Textarea::make('body')->label($t('body'))->rows(8)->maxLength(20000)->columnSpanFull(),
            ]),
            Section::make($t('images'))->columnSpanFull()->schema([
                FileUpload::make('cover')->label($t('cover'))->image()->disk('uploads')->directory('portfolio')->maxSize(8192),
                FileUpload::make('images')->label($t('gallery'))->image()->multiple()->reorderable()->panelLayout('grid')->disk('uploads')->directory('portfolio')->maxSize(8192)->maxFiles(40),
            ]),
            Section::make()->columns(3)->columnSpanFull()->schema([
                Toggle::make('is_published')->label($t('published'))->default(true),
                Toggle::make('is_featured')->label($t('featured')),
                TextInput::make('sort')->label($t('sort'))->numeric()->default(0),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        $t = fn (string $key) => __('qalam-portfolio::messages.'.$key);

        return $table
            ->reorderable('sort')
            ->defaultSort('sort')
            ->columns([
                ImageColumn::make('cover')->label('')->disk('uploads'),
                TextColumn::make('title')->label($t('project_title'))->searchable()->description(fn (Project $r) => $r->client),
                TextColumn::make('category')->label($t('category'))->badge()->placeholder('—'),
                TextColumn::make('year')->label($t('year'))->placeholder('—'),
                IconColumn::make('is_featured')->label($t('featured'))->boolean(),
                IconColumn::make('is_published')->label($t('published'))->boolean(),
            ])
            ->filters([
                SelectFilter::make('category')->label($t('category'))->options(fn () => array_combine(Project::categories(), Project::categories()) ?: []),
            ])
            ->recordActions([
                Action::make('view')->label($t('view'))->icon('heroicon-o-arrow-top-right-on-square')->color('gray')
                    ->url(fn (Project $r) => url('/'.app(PluginManager::class)->instance('qalam-portfolio')->base().'/'.$r->slug), shouldOpenInNewTab: true),
                EditAction::make(),
            ])
            ->toolbarActions([DeleteBulkAction::make()]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListProjects::route('/'),
            'create' => CreateProject::route('/create'),
            'edit' => EditProject::route('/{record}/edit'),
        ];
    }
}
