<?php

namespace QalamTestimonials\Filament\Resources\Testimonials;

use App\Filament\Concerns\InAdminHub;
use BackedEnum;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use QalamTestimonials\Filament\Resources\Testimonials\Pages\CreateTestimonial;
use QalamTestimonials\Filament\Resources\Testimonials\Pages\EditTestimonial;
use QalamTestimonials\Filament\Resources\Testimonials\Pages\ListTestimonials;
use QalamTestimonials\Models\Testimonial;
use UnitEnum;

class TestimonialResource extends Resource
{
    use InAdminHub;

    protected static ?string $model = Testimonial::class;

    protected static ?string $slug = 'qalam-testimonials';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-chat-bubble-bottom-center-text';

    protected static ?int $navigationSort = 36;

    public static function getNavigationGroup(): string|UnitEnum|null
    {
        return __('admin.nav.content');
    }

    public static function getNavigationLabel(): string
    {
        return __('qalam-testimonials::messages.title');
    }

    public static function getModelLabel(): string
    {
        return __('qalam-testimonials::messages.testimonial');
    }

    public static function getPluralModelLabel(): string
    {
        return __('qalam-testimonials::messages.title');
    }

    public static function canViewAny(): bool
    {
        return auth()->user()?->can('pages.manage') ?? false;
    }

    public static function form(Schema $schema): Schema
    {
        $t = fn (string $key) => __('qalam-testimonials::messages.'.$key);

        return $schema->components([
            TextInput::make('name')->label($t('name'))->required()->maxLength(120),
            TextInput::make('role')->label($t('role'))->maxLength(160),
            Textarea::make('quote')->label($t('quote'))->required()->rows(4)->maxLength(2000)->columnSpanFull(),
            Select::make('rating')->label($t('stars'))->options([5 => '★★★★★', 4 => '★★★★', 3 => '★★★', 2 => '★★', 1 => '★'])->placeholder('—'),
            Select::make('locale')->label($t('language'))->options(collect(config('qalam.locales'))->map(fn ($l) => $l['name'])->all())->default(app()->getLocale())->required()->native(false),
            FileUpload::make('photo')->label($t('photo'))->image()->avatar()->disk('uploads')->directory('testimonials')->maxSize(2048),
            TextInput::make('sort')->label($t('sort'))->numeric()->default(0),
            Toggle::make('is_active')->label($t('active'))->default(true)->inline(false),
        ]);
    }

    public static function table(Table $table): Table
    {
        $t = fn (string $key) => __('qalam-testimonials::messages.'.$key);

        return $table
            ->reorderable('sort')
            ->defaultSort('sort')
            ->columns([
                ImageColumn::make('photo')->label('')->disk('uploads')->circular(),
                TextColumn::make('name')->label($t('name'))->searchable()->description(fn (Testimonial $r) => $r->role),
                TextColumn::make('quote')->label($t('quote'))->limit(70),
                TextColumn::make('rating')->label($t('stars'))->formatStateUsing(fn ($state) => $state ? str_repeat('★', (int) $state) : '—'),
                IconColumn::make('is_active')->label($t('active'))->boolean(),
            ])
            ->recordActions([EditAction::make()])
            ->toolbarActions([DeleteBulkAction::make()]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListTestimonials::route('/'),
            'create' => CreateTestimonial::route('/create'),
            'edit' => EditTestimonial::route('/{record}/edit'),
        ];
    }
}
