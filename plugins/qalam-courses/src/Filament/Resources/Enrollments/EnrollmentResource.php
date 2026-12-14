<?php

namespace QalamCourses\Filament\Resources\Enrollments;

use App\Support\Locales;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Resources\Resource;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use QalamCourses\Filament\Resources\Enrollments\Pages\ListEnrollments;
use QalamCourses\Models\Course;
use QalamCourses\Models\Enrollment;
use UnitEnum;

class EnrollmentResource extends Resource
{
    protected static ?string $model = Enrollment::class;

    protected static ?string $slug = 'qalam-course-learners';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-user-group';

    protected static ?int $navigationSort = 43;

    public static function getNavigationGroup(): string|UnitEnum|null
    {
        return __('admin.nav.content');
    }

    public static function getNavigationLabel(): string
    {
        return __('qalam-courses::messages.learners');
    }

    public static function getModelLabel(): string
    {
        return __('qalam-courses::messages.learner');
    }

    public static function getPluralModelLabel(): string
    {
        return __('qalam-courses::messages.learners');
    }

    public static function canViewAny(): bool
    {
        return auth()->user()?->can('customers.manage') ?? false;
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->with(['member:id,name,email', 'course:id,title']);
    }

    public static function table(Table $table): Table
    {
        $t = fn (string $key) => __('qalam-courses::messages.'.$key);

        return $table
            ->defaultSort('updated_at', 'desc')
            ->columns([
                TextColumn::make('member.name')->label($t('learner'))->weight('bold')->description(fn (Enrollment $r) => $r->member?->email)
                    ->searchable(['name', 'email']),
                TextColumn::make('course.title')->label($t('course'))->placeholder('—'),
                TextColumn::make('progress')->label($t('progress'))->getStateUsing(fn (Enrollment $r) => $r->progress().'%'),
                TextColumn::make('completed_at')->label($t('completed_at'))->formatStateUsing(fn ($state) => $state ? qalam_admin_date($state) : null)->placeholder('—')->sortable(),
                TextColumn::make('certificate_code')->label($t('certificate'))->placeholder('—')->fontFamily('mono')
                    ->url(fn (Enrollment $r) => $r->certificate_code ? Locales::url('/courses/certificate/'.$r->certificate_code) : null, shouldOpenInNewTab: true),
                TextColumn::make('created_at')->label($t('enrolled_at'))->formatStateUsing(fn ($state) => qalam_admin_date($state))->sortable()->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('course_id')->label($t('course'))->options(fn () => Course::query()->orderBy('sort')->pluck('title', 'id')->all()),
                TernaryFilter::make('completed_at')->label($t('completed'))->nullable(),
            ])
            ->recordActions([DeleteAction::make()])
            ->toolbarActions([DeleteBulkAction::make()]);
    }

    public static function getPages(): array
    {
        return ['index' => ListEnrollments::route('/')];
    }
}
