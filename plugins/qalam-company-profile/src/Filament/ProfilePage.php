<?php

namespace QalamCompanyProfile\Filament;

use App\Models\Category;
use App\Models\Post;
use App\Plugins\PluginManager;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Builder;
use Filament\Forms\Components\Builder\Block;
use Filament\Forms\Components\ColorPicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Tabs;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use QalamCompanyProfile\Config;
use UnitEnum;

class ProfilePage extends Page
{
    protected static ?string $slug = 'qalam-company-profile';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-book-open';

    protected static ?int $navigationSort = 26;

    protected string $view = 'qalam-company-profile::admin';

    public ?array $data = [];

    public static function getNavigationGroup(): string|UnitEnum|null
    {
        return __('admin.nav.appearance');
    }

    public static function getNavigationLabel(): string
    {
        return __('qalam-company-profile::messages.title');
    }

    public function getTitle(): string
    {
        return __('qalam-company-profile::messages.title');
    }

    public static function canAccess(): bool
    {
        return auth()->user()?->can('settings.manage') ?? false;
    }

    public function mount(): void
    {
        $config = Config::get();

        $config['sections'] = array_map(function ($section) {
            if (! is_array($section) || ! is_array($section['data'] ?? null)) {
                return $section;
            }

            $section['data']['new_page'] = Config::pageBreak($section['data']['new_page'] ?? null);

            return $section;
        }, (array) $config['sections']);

        $this->form->fill($config);
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('view')->label($this->t('view'))->icon('heroicon-o-eye')->color('gray')
                ->url(url('/company-profile?preview=1'), shouldOpenInNewTab: true),
            Action::make('pdf')->label($this->t('download_pdf'))->icon('heroicon-o-arrow-down-tray')
                ->url(url('/company-profile?preview=1&print=1'), shouldOpenInNewTab: true),
        ];
    }

    public function form(Schema $schema): Schema
    {
        $t = fn (string $key) => $this->t($key);

        return $schema
            ->statePath('data')
            ->components([
                Tabs::make()->persistTabInQueryString()->tabs([
                    Tab::make($t('tab_identity'))->icon('heroicon-o-identification')->schema([
                        Grid::make(2)->schema([
                            TextInput::make('company_name')->label($t('company_name'))->helperText($t('company_name_help'))->maxLength(150),
                            TextInput::make('slogan')->label($t('slogan'))->helperText($t('slogan_help'))->maxLength(200),
                            TextInput::make('edition')->label($t('edition'))->helperText($t('edition_help'))->maxLength(80),
                            Select::make('language')->label($t('language'))->native(false)
                                ->placeholder($t('language_site'))
                                ->options(collect(config('qalam.locales'))->map(fn (array $l) => $l['name'])->all()),
                            FileUpload::make('logo')->label($t('logo'))->helperText($t('logo_help'))
                                ->image()->disk('uploads')->directory('company-profile')->visibility('public')->maxSize(2048),
                            FileUpload::make('cover_logo')->label($t('cover_logo'))->helperText($t('cover_logo_help'))
                                ->image()->disk('uploads')->directory('company-profile')->visibility('public')->maxSize(2048),
                            FileUpload::make('cover_image')->label($t('cover_image'))->helperText($t('cover_image_help'))
                                ->image()->disk('uploads')->directory('company-profile')->visibility('public')->maxSize(8192),
                        ]),
                    ]),

                    Tab::make($t('tab_sections'))->icon('heroicon-o-queue-list')->schema([
                        Builder::make('sections')->hiddenLabel()
                            ->helperText($t('sections_help'))
                            ->blocks($this->blocks())
                            ->reorderable()->collapsible()->collapsed()->cloneable()
                            ->blockNumbers(false)
                            ->addActionLabel($t('add_section')),
                    ]),

                    Tab::make($t('tab_design'))->icon('heroicon-o-swatch')->schema([
                        Grid::make(2)->schema([
                            Radio::make('orientation')->label($t('orientation'))->required()
                                ->options(['portrait' => $t('portrait'), 'landscape' => $t('landscape')])
                                ->descriptions(['portrait' => $t('portrait_help'), 'landscape' => $t('landscape_help')]),
                            Radio::make('design')->label($t('design'))->required()
                                ->options(['modern' => $t('design_modern'), 'classic' => $t('design_classic'), 'minimal' => $t('design_minimal'), 'curves' => $t('design_curves'), 'side' => $t('design_side'), 'heritage' => $t('design_heritage'), 'bold' => $t('design_bold'), 'luxury' => $t('design_luxury'), 'soft' => $t('design_soft'), 'tech' => $t('design_tech')])
                                ->descriptions(['modern' => $t('design_modern_help'), 'classic' => $t('design_classic_help'), 'minimal' => $t('design_minimal_help'), 'curves' => $t('design_curves_help'), 'side' => $t('design_side_help'), 'heritage' => $t('design_heritage_help'), 'bold' => $t('design_bold_help'), 'luxury' => $t('design_luxury_help'), 'soft' => $t('design_soft_help'), 'tech' => $t('design_tech_help')])
                                ->columns(2),
                            Radio::make('viewer')->label($t('viewer'))->required()
                                ->options(['book' => $t('viewer_book'), 'pages' => $t('viewer_pages')])
                                ->descriptions(['book' => $t('viewer_book_help'), 'pages' => $t('viewer_pages_help')])
                                ->columnSpanFull(),
                            Toggle::make('use_theme_colors')->label($t('use_theme_colors'))->live()->columnSpanFull(),
                            ColorPicker::make('primary')->label($t('primary'))->extraInputAttributes(['dir' => 'ltr'])
                                ->regex('/^#[0-9a-fA-F]{6}$/')->hidden(fn (Get $get) => (bool) $get('use_theme_colors')),
                            ColorPicker::make('accent')->label($t('accent'))->extraInputAttributes(['dir' => 'ltr'])
                                ->regex('/^#[0-9a-fA-F]{6}$/')->hidden(fn (Get $get) => (bool) $get('use_theme_colors')),
                            Toggle::make('page_numbers')->label($t('page_numbers')),
                            Toggle::make('back_cover')->label($t('back_cover')),
                            Toggle::make('qr')->label($t('qr'))->helperText($t('qr_help')),
                        ]),
                    ]),

                    Tab::make($t('tab_publish'))->icon('heroicon-o-globe-alt')->schema([
                        Radio::make('access')->label($t('access'))->required()
                            ->options(['public' => $t('access_public'), 'users' => $t('access_users'), 'off' => $t('access_off')])
                            ->helperText(fn () => $this->t('access_help', ['url' => url('/company-profile')])),
                        Toggle::make('footer_link')->label($t('footer_link_toggle')),
                    ]),
                ]),
            ]);
    }

    /** @return list<Block> */
    private function blocks(): array
    {
        $t = fn (string $key) => $this->t($key);
        $title = fn () => TextInput::make('title')->label($t('section_title'))->helperText($t('section_title_help'))->maxLength(120);
        $hidden = fn () => Grid::make(2)->schema([
            Radio::make('new_page')->label($t('new_page'))->default('auto')
                ->options(['auto' => $t('new_page_auto'), 'always' => $t('new_page_always'), 'continue' => $t('new_page_continue')]),
            Toggle::make('hidden')->label($t('section_hidden')),
        ]);
        $imageLayout = fn () => Radio::make('image_layout')->label($t('image_layout'))->inline()->default('side')
            ->options(['side' => $t('image_side'), 'banner' => $t('image_banner')]);
        $body = fn (string $key = 'body') => Textarea::make($key)->label($t('body'))->helperText($t('body_help'))->rows(8)->maxLength(8000);
        $image = fn (string $key = 'image') => FileUpload::make($key)->label($t('image'))->image()->disk('uploads')->directory('company-profile')->visibility('public')->maxSize(8192);
        $limit = fn (int $default, int $max) => TextInput::make('limit')->label($t('limit'))->numeric()->minValue(1)->maxValue($max)->default($default);
        $pages = fn () => Post::query()->ofType(Post::TYPE_PAGE)->published()->orderBy('title')->limit(500)->pluck('title', 'id')->all();
        $categories = fn () => Category::query()->orderBy('name')->limit(500)->pluck('name', 'id')->all();
        $block = fn (string $type, string $icon, array $schema) => Block::make($type)
            ->label(fn (?array $state) => trim((string) ($state['title'] ?? '')) ?: $t('sections.'.$type))
            ->icon($icon)->schema([...$schema, $hidden()]);

        return [
            $block('toc', 'heroicon-o-list-bullet', [$title()]),
            $block('about', 'heroicon-o-building-office', [
                $title(),
                Radio::make('source')->label($t('source'))->options(['text' => $t('source_text'), 'page' => $t('source_page')])->default('text')->inline()->live(),
                Select::make('page_id')->label($t('page'))->options($pages)->searchable()->visible(fn (Get $get) => $get('source') === 'page'),
                $body()->visible(fn (Get $get) => $get('source') !== 'page'),
                $image(),
                $imageLayout(),
            ]),
            $block('vision', 'heroicon-o-light-bulb', [
                $title(),
                Textarea::make('vision')->label($t('vision'))->rows(3)->maxLength(1000),
                Textarea::make('mission')->label($t('mission'))->rows(3)->maxLength(1000),
                Textarea::make('values')->label($t('values'))->helperText($t('values_help'))->rows(4)->maxLength(1000),
            ]),
            $block('services', 'heroicon-o-briefcase', [
                $title(),
                Radio::make('source')->label($t('source'))->default('manual')->live()
                    ->options(['manual' => $t('source_manual'), 'category' => $t('source_category'), 'children' => $t('source_children')]),
                Select::make('category_id')->label($t('category'))->options($categories)->searchable()->visible(fn (Get $get) => $get('source') === 'category'),
                Select::make('parent_id')->label($t('parent_page'))->options($pages)->searchable()->visible(fn (Get $get) => $get('source') === 'children'),
                Repeater::make('items')->label($t('services_items'))->visible(fn (Get $get) => ($get('source') ?? 'manual') === 'manual')
                    ->schema([
                        TextInput::make('title')->label($t('item_title'))->required()->maxLength(120),
                        Textarea::make('description')->label($t('item_text'))->rows(2)->maxLength(600),
                        Select::make('icon')->label($t('icon'))->helperText($t('icon_help'))
                            ->options(fn () => \QalamCompanyProfile\Icons::options())->allowHtml()->native(false),
                        $image(),
                    ])->collapsible()->reorderable()->itemLabel(fn (array $state) => $state['title'] ?? null)->defaultItems(0)->maxItems(24),
                $limit(9, 24),
            ]),
            $block('stats', 'heroicon-o-chart-bar', [
                $title(),
                Textarea::make('intro')->label($t('intro'))->rows(2)->maxLength(600),
                Repeater::make('items')->label($t('stats_items'))->schema([
                    TextInput::make('value')->label($t('stat_value'))->placeholder('+120')->required()->maxLength(20),
                    TextInput::make('label')->label($t('stat_label'))->required()->maxLength(60),
                ])->columns(2)->reorderable()->defaultItems(0)->maxItems(8),
            ]),
            $block('page', 'heroicon-o-document-text', [
                $title(),
                Select::make('page_id')->label($t('page'))->options($pages)->searchable()->required(),
                $image(),
                $imageLayout(),
            ]),
            $block('text', 'heroicon-o-pencil-square', [$title(), $body(), $image(), $imageLayout()]),
            $block('portfolio', 'heroicon-o-photo', [$title(), $limit(6, 12)]),
            $block('testimonials', 'heroicon-o-chat-bubble-left-right', [$title(), $limit(4, 8)]),
            $block('clients', 'heroicon-o-building-library', [$title()]),
            $block('team', 'heroicon-o-user-group', [
                $title(),
                Repeater::make('members')->label($t('team_members'))->schema([
                    TextInput::make('name')->label($t('member_name'))->required()->maxLength(100),
                    TextInput::make('role')->label($t('member_role'))->maxLength(100),
                    Textarea::make('bio')->label($t('member_bio'))->rows(2)->maxLength(400),
                    FileUpload::make('photo')->label($t('member_photo'))->image()->avatar()->disk('uploads')->directory('company-profile')->visibility('public')->maxSize(4096),
                ])->columns(2)->collapsible()->reorderable()->itemLabel(fn (array $state) => $state['name'] ?? null)->defaultItems(0)->maxItems(16),
            ]),
            $block('posts', 'heroicon-o-newspaper', [
                $title(),
                Select::make('category_id')->label($t('category_optional'))->options($categories)->searchable(),
                $limit(4, 12),
            ]),
            $block('legal', 'heroicon-o-shield-check', [$title()]),
            $block('contact', 'heroicon-o-phone', [
                $title(),
                Grid::make(2)->schema([
                    TextInput::make('phone')->label($t('phone'))->tel()->maxLength(25)->extraInputAttributes(['dir' => 'ltr']),
                    TextInput::make('whatsapp')->label($t('whatsapp'))->helperText($t('whatsapp_help'))->maxLength(20)->extraInputAttributes(['dir' => 'ltr']),
                    TextInput::make('email')->label($t('email'))->email()->maxLength(160)->extraInputAttributes(['dir' => 'ltr']),
                    TextInput::make('website')->label($t('website'))->url()->maxLength(300)->placeholder(url('/'))->extraInputAttributes(['dir' => 'ltr']),
                    TextInput::make('address')->label($t('address'))->maxLength(300)->columnSpanFull(),
                    TextInput::make('hours')->label($t('hours'))->maxLength(150),
                ]),
                Textarea::make('note')->label($t('contact_note'))->rows(2)->maxLength(500),
            ]),
        ];
    }

    public function save(): void
    {
        abort_unless(static::canAccess(), 403);

        Config::save($this->form->getState());

        Notification::make()->title($this->t('saved'))->success()
            ->actions([Action::make('open')->label($this->t('view'))->url(url('/company-profile?preview=1'), shouldOpenInNewTab: true)])
            ->send();
    }

    private function t(string $key, array $replace = []): string
    {
        return (string) __('qalam-company-profile::messages.'.$key, $replace);
    }
}
