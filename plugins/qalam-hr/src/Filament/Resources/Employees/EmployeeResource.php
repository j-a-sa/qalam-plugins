<?php

namespace QalamHr\Filament\Resources\Employees;

use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use QalamHr\Filament\Resources\Employees\Pages\CreateEmployee;
use QalamHr\Filament\Resources\Employees\Pages\EditEmployee;
use QalamHr\Filament\Resources\Employees\Pages\ListEmployees;
use QalamHr\Filament\Resources\Employees\Pages\ViewEmployee;
use QalamHr\Filament\Resources\Shared;
use QalamHr\Hr;
use QalamHr\Models\Department;
use QalamHr\Models\Document;
use QalamHr\Models\Employee;
use QalamHr\Models\Leave;

class EmployeeResource extends Resource
{
    use Shared;

    protected static ?string $model = Employee::class;

    protected static ?string $slug = 'qalam-hr-employees';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-identification';

    protected static ?int $navigationSort = 1;

    protected static ?string $recordTitleAttribute = 'name';

    public static function getNavigationLabel(): string
    {
        return self::t('employees');
    }

    public static function getModelLabel(): string
    {
        return self::t('employee');
    }

    public static function getPluralModelLabel(): string
    {
        return self::t('employees');
    }

    public static function getGloballySearchableAttributes(): array
    {
        return ['name', 'number', 'email', 'phone'];
    }

    public static function employeeOptions(bool $current = true): array
    {
        return Employee::query()->when($current, fn ($q) => $q->current())->orderBy('name')->limit(1000)->get(['id', 'name', 'number'])
            ->mapWithKeys(fn (Employee $e) => [$e->id => $e->name.' · '.$e->number])->all();
    }

    public static function userOptions(): array
    {
        return \App\Models\User::query()->orderBy('name')->limit(500)->get(['id', 'name', 'email'])
            ->mapWithKeys(fn ($u) => [$u->id => $u->name.' — '.$u->email])->all();
    }

    public static function form(Schema $schema): Schema
    {
        $t = fn (string $key) => self::t($key);

        return $schema->components([
            Section::make($t('personal'))->columns(2)->columnSpanFull()->schema([
                TextInput::make('name')->label($t('name'))->required()->maxLength(160),
                TextInput::make('email')->label($t('email'))->email()->maxLength(190),
                TextInput::make('phone')->label($t('phone'))->tel()->maxLength(30),
                TextInput::make('national_id')->label($t('national_id'))->maxLength(30)->helperText($t('national_id_help')),
                TextInput::make('nationality')->label($t('nationality'))->maxLength(60),
                DatePicker::make('birth_date')->label($t('birth_date'))->native(false)->maxDate(now()),
            ]),
            Section::make($t('job'))->columns(2)->columnSpanFull()->schema([
                TextInput::make('job_title')->label($t('job_title'))->maxLength(120),
                Select::make('department_id')->label($t('department'))->options(fn () => Department::query()->orderBy('name')->pluck('name', 'id')->all())->searchable()->placeholder('—'),
                Select::make('manager_id')->label($t('manager'))->options(fn (?Employee $record) => collect(self::employeeOptions())->except($record?->id)->all())->searchable()->placeholder('—'),
                Select::make('contract_type')->label($t('contract_type'))->options(Employee::contracts())->default('full_time')->required()->native(false),
                Select::make('status')->label($t('status'))->options(Employee::statuses())->default('active')->required()->native(false)->live(),
                DatePicker::make('hired_on')->label($t('hired_on'))->native(false)->default(now()),
                DatePicker::make('left_on')->label($t('left_on'))->native(false)->visible(fn ($get) => $get('status') === 'left'),
                TextInput::make('salary')->label($t('salary'))->numeric()->minValue(0)->maxValue(9999999999)->suffix($t('currency')),
                TextInput::make('annual_leave')->label($t('annual_leave'))->numeric()->integer()->minValue(0)->maxValue(365)->helperText($t('annual_leave_help')),
                Select::make('user_id')->label($t('user'))->options(fn () => self::userOptions())->searchable()->placeholder('—')->helperText($t('user_help')),
            ]),
            Textarea::make('notes')->label($t('notes'))->rows(3)->maxLength(5000)->columnSpanFull(),
        ]);
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->with(['department:id,name']);
    }

    public static function table(Table $table): Table
    {
        $t = fn (string $key) => self::t($key);

        return $table
            ->defaultSort('name')
            ->columns([
                TextColumn::make('name')->label($t('name'))->searchable(['name', 'number', 'email', 'phone'])->sortable()->weight('bold')
                    ->description(fn (Employee $r) => implode(' · ', array_filter([$r->number, $r->job_title]))),
                TextColumn::make('department.name')->label($t('department'))->placeholder('—')->toggleable(),
                TextColumn::make('status')->label($t('status'))->badge()->formatStateUsing(fn ($state) => Employee::statuses()[$state] ?? $state)
                    ->color(fn ($state) => Employee::statusColor($state)),
                TextColumn::make('hired_on')->label($t('hired_on'))->date()->sortable()->placeholder('—')->toggleable(),
                TextColumn::make('phone')->label($t('phone'))->placeholder('—')->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('status')->label($t('status'))->options(Employee::statuses()),
                SelectFilter::make('department_id')->label($t('department'))->options(fn () => Department::query()->orderBy('name')->pluck('name', 'id')->all()),
            ])
            ->recordActions([ViewAction::make()->iconButton(), EditAction::make()->iconButton()])
            ->toolbarActions([DeleteBulkAction::make()]);
    }

    public static function leaveAction(): Action
    {
        $t = fn (string $key) => self::t($key);

        return Action::make('leave')->label($t('add_leave'))->icon('heroicon-o-calendar-days')
            ->schema([
                Select::make('type')->label($t('leave_type'))->options(Leave::types())->default('annual')->required()->native(false),
                DatePicker::make('starts_on')->label($t('starts_on'))->required()->native(false)->default(now()),
                DatePicker::make('ends_on')->label($t('ends_on'))->required()->native(false)->default(now())->afterOrEqual('starts_on'),
                Select::make('status')->label($t('status'))->options(Leave::statuses())->default('approved')->required()->native(false),
                Textarea::make('reason')->label($t('reason'))->rows(2)->maxLength(2000),
            ])
            ->action(function (array $data, Employee $record) {
                $leave = $record->leaves()->create(collect($data)->except('status')->all() + ['status' => 'pending']);

                if ($data['status'] !== 'pending') {
                    Hr::decide($leave, $data['status'] === 'approved');
                }
            })
            ->successNotificationTitle($t('saved'));
    }

    public static function documentFields(): array
    {
        $t = fn (string $key) => self::t($key);

        return [
            TextInput::make('title')->label($t('document_title'))->required()->maxLength(160)->datalist([$t('doc_iqama'), $t('doc_passport'), $t('doc_contract'), $t('doc_license'), $t('cv')]),
            DatePicker::make('expires_on')->label($t('expires_on'))->native(false),
            FileUpload::make('path')->label($t('file'))->disk(Document::DISK)->directory(Document::DIRECTORY.'/'.now()->format('Y/m'))
                ->visibility('private')->storeFileNamesIn('file_name')->maxSize(Document::MAX_KB)->acceptedFileTypes(Document::TYPES),
        ];
    }

    public static function documentAction(): Action
    {
        return Action::make('document')->label(self::t('add_document'))->icon('heroicon-o-paper-clip')->color('gray')
            ->schema(self::documentFields())
            ->action(fn (array $data, Employee $record) => $record->documents()->create($data))
            ->successNotificationTitle(self::t('saved'));
    }

    public static function getPages(): array
    {
        return [
            'index' => ListEmployees::route('/'),
            'create' => CreateEmployee::route('/create'),
            'view' => ViewEmployee::route('/{record}'),
            'edit' => EditEmployee::route('/{record}/edit'),
        ];
    }
}
