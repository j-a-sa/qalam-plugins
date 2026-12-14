<?php

namespace QalamCourses\Filament\Resources\Courses;

use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\FileUpload;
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
use QalamCourses\Filament\Resources\Courses\Pages\CreateCourse;
use QalamCourses\Filament\Resources\Courses\Pages\EditCourse;
use QalamCourses\Filament\Resources\Courses\Pages\ListCourses;
use QalamCourses\Filament\Resources\Courses\RelationManagers\LessonsRelationManager;
use QalamCourses\Filament\Resources\Enrollments\EnrollmentResource;
use QalamCourses\Models\Course;
use QalamMemberships\Models\Plan;
use UnitEnum;

class CourseResource extends Resource
{
    protected static ?string $model = Course::class;

    protected static ?string $slug = 'qalam-courses';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-academic-cap';

    protected static ?int $navigationSort = 42;

    public static function getNavigationGroup(): string|UnitEnum|null
    {
        return __('admin.nav.content');
    }

    public static function getNavigationLabel(): string
    {
        return __('qalam-courses::messages.courses');
    }

    public static function getModelLabel(): string
    {
        return __('qalam-courses::messages.course');
    }

    public static function getPluralModelLabel(): string
    {
        return __('qalam-courses::messages.courses');
    }

    public static function canViewAny(): bool
    {
        return auth()->user()?->can('pages.manage') ?? false;
    }

    public static function form(Schema $schema): Schema
    {
        $t = fn (string $key) => __('qalam-courses::messages.'.$key);

        return $schema->components([
            Section::make()->columns(2)->columnSpanFull()->schema([
                TextInput::make('title')->label($t('course_title'))->required()->maxLength(200),
                TextInput::make('slug')->label($t('slug'))->maxLength(200)->extraInputAttributes(['dir' => 'ltr']),
                Textarea::make('summary')->label($t('summary'))->rows(2)->maxLength(500)->columnSpanFull(),
                MarkdownEditor::make('description')->label($t('description'))->columnSpanFull()
                    ->toolbarButtons(['heading', 'bold', 'italic', 'bulletList', 'orderedList', 'link', 'undo', 'redo']),
                FileUpload::make('image')->label($t('image'))->image()->disk('uploads')->directory('courses')->visibility('public')->maxSize(4096)->columnSpanFull(),
                Select::make('level')->label($t('level'))->placeholder('—')
                    ->options(collect(Course::LEVELS)->mapWithKeys(fn ($l) => [$l => $t('level_'.$l)])->all()),
                Select::make('plan_ids')->label($t('plans'))->helperText($t('plans_help'))->multiple()
                    ->options(fn () => Plan::query()->orderBy('sort')->pluck('name', 'id')->all()),
                Toggle::make('certificate')->label($t('certificate_toggle'))->default(true)->inline(false),
                Toggle::make('is_active')->label($t('active'))->default(true)->inline(false),
                TextInput::make('sort')->label($t('sort'))->numeric()->default(0),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        $t = fn (string $key) => __('qalam-courses::messages.'.$key);

        return $table
            ->defaultSort('sort')
            ->columns([
                TextColumn::make('title')->label($t('course_title'))->searchable()->weight('bold')->description(fn (Course $r) => $r->summary ? str($r->summary)->limit(80) : null),
                TextColumn::make('lessons_count')->label($t('lessons'))->numeric()->sortable(),
                TextColumn::make('enrollments_count')->label($t('learners'))->numeric()->sortable()
                    ->url(fn (Course $r) => EnrollmentResource::canViewAny() ? EnrollmentResource::getUrl('index', ['filters' => ['course_id' => ['value' => $r->id]]]) : null),
                ToggleColumn::make('is_active')->label($t('active')),
            ])
            ->recordActions([
                Action::make('open')->label($t('view_course'))->icon('heroicon-o-arrow-top-right-on-square')->color('gray')->iconButton()
                    ->url(fn (Course $r) => $r->url(), shouldOpenInNewTab: true),
                EditAction::make(),
            ])
            ->toolbarActions([DeleteBulkAction::make()]);
    }

    public static function getRelations(): array
    {
        return [LessonsRelationManager::class];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListCourses::route('/'),
            'create' => CreateCourse::route('/create'),
            'edit' => EditCourse::route('/{record}/edit'),
        ];
    }
}
