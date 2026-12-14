<?php

namespace QalamJobs\Filament\Resources\Jobs;

use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\MarkdownEditor;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ToggleColumn;
use Filament\Tables\Table;
use QalamJobs\Filament\Resources\Applications\ApplicationResource;
use QalamJobs\Filament\Resources\Jobs\Pages\CreateJob;
use QalamJobs\Filament\Resources\Jobs\Pages\EditJob;
use QalamJobs\Filament\Resources\Jobs\Pages\ListJobs;
use QalamJobs\Models\Job;
use UnitEnum;

class JobResource extends Resource
{
    protected static ?string $model = Job::class;

    protected static ?string $slug = 'qalam-jobs';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-briefcase';

    protected static ?int $navigationSort = 40;

    public static function getNavigationGroup(): string|UnitEnum|null
    {
        return __('admin.nav.content');
    }

    public static function getNavigationLabel(): string
    {
        return __('qalam-jobs::messages.jobs');
    }

    public static function getModelLabel(): string
    {
        return __('qalam-jobs::messages.job');
    }

    public static function getPluralModelLabel(): string
    {
        return __('qalam-jobs::messages.jobs');
    }

    public static function canViewAny(): bool
    {
        return auth()->user()?->can('pages.manage') ?? false;
    }

    public static function options(string $prefix, array $keys): array
    {
        return collect($keys)->mapWithKeys(fn ($k) => [$k => __('qalam-jobs::messages.'.$prefix.'_'.$k)])->all();
    }

    public static function form(Schema $schema): Schema
    {
        $t = fn (string $key) => __('qalam-jobs::messages.'.$key);

        return $schema->components([
            Section::make()->columns(2)->columnSpanFull()->schema([
                TextInput::make('title')->label($t('job_title'))->required()->maxLength(200),
                TextInput::make('slug')->label($t('slug'))->maxLength(200)->extraInputAttributes(['dir' => 'ltr']),
                TextInput::make('department')->label($t('department'))->maxLength(80)->datalist(fn () => Job::query()->whereNotNull('department')->distinct()->orderBy('department')->pluck('department')->all()),
                TextInput::make('location')->label($t('location'))->maxLength(120),
                Select::make('type')->label($t('type'))->options(self::options('type', Job::TYPES))->default('full_time')->required(),
                Select::make('workplace')->label($t('workplace'))->options(self::options('workplace', Job::WORKPLACES))->default('onsite')->required(),
                TextInput::make('salary')->label($t('salary'))->helperText($t('salary_help'))->maxLength(120),
                DateTimePicker::make('closes_at')->label($t('closes_at'))->seconds(false)->native(false),
                Textarea::make('summary')->label($t('summary'))->rows(2)->maxLength(500)->columnSpanFull(),
                MarkdownEditor::make('description')->label($t('description'))->columnSpanFull()
                    ->toolbarButtons(['heading', 'bold', 'italic', 'bulletList', 'orderedList', 'link', 'undo', 'redo']),
                Toggle::make('is_active')->label($t('active'))->default(true)->inline(false),
                TextInput::make('sort')->label($t('sort'))->numeric()->default(0),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        $t = fn (string $key) => __('qalam-jobs::messages.'.$key);

        return $table
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('title')->label($t('job_title'))->searchable()->weight('bold')->description(fn (Job $r) => implode(' · ', array_filter([$r->department, $r->location]))),
                TextColumn::make('type')->label($t('type'))->badge()->formatStateUsing(fn ($state) => $t('type_'.$state)),
                TextColumn::make('applications_count')->label($t('applications'))->numeric()->sortable()
                    ->url(fn (Job $r) => ApplicationResource::canViewAny() ? ApplicationResource::getUrl('index', ['filters' => ['job_id' => ['value' => $r->id]]]) : null),
                TextColumn::make('closes_at')->label($t('closes_at'))->formatStateUsing(fn ($state) => $state ? qalam_admin_date($state) : null)->placeholder('—')->sortable(),
                ToggleColumn::make('is_active')->label($t('active')),
            ])
            ->recordActions([
                Action::make('open')->label($t('view_job'))->icon('heroicon-o-arrow-top-right-on-square')->color('gray')->iconButton()
                    ->url(fn (Job $r) => $r->url(), shouldOpenInNewTab: true),
                EditAction::make(),
            ])
            ->toolbarActions([DeleteBulkAction::make()]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListJobs::route('/'),
            'create' => CreateJob::route('/create'),
            'edit' => EditJob::route('/{record}/edit'),
        ];
    }
}
