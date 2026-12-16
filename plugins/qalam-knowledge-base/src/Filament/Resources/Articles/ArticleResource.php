<?php

namespace QalamKnowledgeBase\Filament\Resources\Articles;

use App\Support\Locales;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\RichEditor;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Group;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use QalamKnowledgeBase\Filament\Resources\Articles\Pages\CreateArticle;
use QalamKnowledgeBase\Filament\Resources\Articles\Pages\EditArticle;
use QalamKnowledgeBase\Filament\Resources\Articles\Pages\ListArticles;
use QalamKnowledgeBase\KnowledgeBase;
use QalamKnowledgeBase\Models\Article;
use QalamKnowledgeBase\Models\Category;
use UnitEnum;

class ArticleResource extends Resource
{
    protected static ?string $model = Article::class;

    protected static ?string $slug = 'qalam-knowledge-base';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-lifebuoy';

    protected static ?int $navigationSort = 1;

    protected static ?string $recordTitleAttribute = 'title';

    public static function t(string $key, array $replace = []): string
    {
        return __('qalam-knowledge-base::messages.'.$key, $replace);
    }

    public static function getNavigationGroup(): string|UnitEnum|null
    {
        return self::t('nav');
    }

    public static function getNavigationLabel(): string
    {
        return self::t('articles');
    }

    public static function getModelLabel(): string
    {
        return self::t('article');
    }

    public static function getPluralModelLabel(): string
    {
        return self::t('articles');
    }

    public static function canViewAny(): bool
    {
        return KnowledgeBase::canManage();
    }

    public static function locales(): array
    {
        return collect(Locales::enabled())->mapWithKeys(fn ($code) => [$code => Locales::name($code)])->all();
    }

    public static function form(Schema $schema): Schema
    {
        $t = fn (string $key) => self::t($key);

        return $schema->columns(3)->components([
            Section::make()->columnSpan(2)->schema([
                TextInput::make('title')->label($t('article_title'))->required()->maxLength(200),
                Textarea::make('summary')->label($t('summary'))->rows(2)->maxLength(300)->helperText($t('summary_help')),
                RichEditor::make('body')->label($t('body'))->json()->required()
                    ->fileAttachmentsDisk('uploads')->fileAttachmentsDirectory('editor/'.now()->format('Y/m'))->fileAttachmentsVisibility('public')
                    ->toolbarButtons([
                        ['bold', 'italic', 'underline', 'link', 'highlight'],
                        ['h2', 'h3'],
                        ['blockquote', 'codeBlock', 'bulletList', 'orderedList'],
                        ['table', 'attachFiles', 'details'],
                        ['undo', 'redo'],
                    ]),
            ]),
            Group::make()->columnSpan(1)->schema([
                Section::make()->schema([
                    Toggle::make('is_published')->label($t('published'))->default(true),
                    DateTimePicker::make('published_at')->label($t('published_at'))->native(false)->helperText($t('published_at_help')),
                    Select::make('category_id')->label($t('category'))->options(fn () => Category::query()->orderBy('sort')->orderBy('name')->pluck('name', 'id')->all())->searchable()->placeholder('—')
                        ->createOptionForm([TextInput::make('name')->label($t('category_name'))->required()->maxLength(120)])
                        ->createOptionUsing(fn (array $data) => Category::query()->create(['name' => $data['name']])->id),
                    Select::make('locale')->label($t('language'))->options(self::locales())->placeholder($t('all_languages'))->visible(fn () => Locales::multilingual()),
                    TextInput::make('slug')->label($t('slug'))->maxLength(200)->helperText($t('slug_help'))->extraInputAttributes(['dir' => 'ltr'])
                        ->rule('regex:/^[\p{L}\p{N}\-]+$/u'),
                    TextInput::make('sort')->label($t('sort'))->numeric()->default(0),
                ]),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        $t = fn (string $key, array $r = []) => self::t($key, $r);

        return $table
            ->defaultSort('updated_at', 'desc')
            ->modifyQueryUsing(fn ($query) => $query->with('category:id,name'))
            ->columns([
                TextColumn::make('title')->label($t('article_title'))->searchable()->weight('bold')->wrap()
                    ->description(fn (Article $a) => $a->category?->name),
                TextColumn::make('locale')->label($t('language'))->badge()->placeholder($t('all_languages'))->formatStateUsing(fn ($state) => Locales::name($state))
                    ->visible(fn () => Locales::multilingual()),
                TextColumn::make('views')->label($t('views'))->numeric()->sortable(),
                TextColumn::make('helpful_yes')->label($t('helpful'))->sortable()
                    ->state(fn (Article $a) => $a->helpfulPercent())
                    ->formatStateUsing(fn ($state, Article $a) => $t('helpful_value', ['percent' => $state, 'votes' => $a->votes()]))
                    ->color(fn ($state) => $state === null ? null : ($state < 50 ? 'danger' : ($state < 75 ? 'warning' : 'success')))
                    ->placeholder('—'),
                IconColumn::make('is_published')->label($t('published'))->boolean(),
                TextColumn::make('updated_at')->label($t('updated_at'))->since()->sortable()->toggleable(),
            ])
            ->filters([
                SelectFilter::make('category_id')->label($t('category'))->relationship('category', 'name'),
                TernaryFilter::make('is_published')->label($t('published')),
            ])
            ->recordActions([
                Action::make('open')->label($t('open'))->icon('heroicon-o-arrow-top-right-on-square')->color('gray')->iconButton()
                    ->url(fn (Article $a) => KnowledgeBase::url($a))->openUrlInNewTab()->visible(fn (Article $a) => $a->is_published),
                Action::make('feedback')->label($t('feedback'))->icon('heroicon-o-chat-bubble-bottom-center-text')->color('gray')->iconButton()
                    ->visible(fn (Article $a) => $a->votes() > 0)
                    ->modalHeading(fn (Article $a) => $t('feedback_on', ['title' => $a->title]))
                    ->modalContent(fn (Article $a) => view('qalam-knowledge-base::feedback', ['items' => $a->feedback()->whereNotNull('comment')->latest('id')->limit(30)->get()]))
                    ->modalSubmitAction(false)->modalCancelActionLabel($t('close')),
                EditAction::make()->iconButton(),
            ])
            ->toolbarActions([DeleteBulkAction::make()]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListArticles::route('/'),
            'create' => CreateArticle::route('/create'),
            'edit' => EditArticle::route('/{record}/edit'),
        ];
    }
}
