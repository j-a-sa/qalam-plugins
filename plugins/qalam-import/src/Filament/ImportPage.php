<?php

namespace QalamImport\Filament;

use BackedEnum;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Illuminate\Support\Facades\Storage;
use QalamImport\Importer;
use QalamImport\MediaQueue;
use QalamImport\Models\MediaTask;
use QalamImport\Models\Run;
use QalamImport\Sources\BloggerApi;
use QalamImport\Sources\BloggerXml;
use QalamImport\Sources\WordPressApi;
use QalamImport\Sources\Wxr;
use Throwable;
use UnitEnum;

class ImportPage extends Page
{
    protected static ?string $slug = 'qalam-import';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-arrow-down-on-square-stack';

    protected static ?int $navigationSort = 33;

    protected string $view = 'qalam-import::page';

    public ?array $data = [];

    public static function getNavigationGroup(): string|UnitEnum|null
    {
        return __('admin.nav.system');
    }

    public static function getNavigationLabel(): string
    {
        return __('qalam-import::messages.title');
    }

    public function getTitle(): string
    {
        return __('qalam-import::messages.title');
    }

    public static function canAccess(): bool
    {
        return auth()->user()?->hasRole('admin') ?? false;
    }

    public function mount(): void
    {
        $this->form->fill([
            'source' => 'wxr',
            'locale' => app()->getLocale(),
            'pages' => true,
            'drafts' => false,
            'images' => true,
            'redirects' => true,
            'comments' => true,
            'authors' => false,
            'menus' => true,
        ]);
    }

    public function form(Schema $schema): Schema
    {
        $t = fn (string $key) => __('qalam-import::messages.'.$key);
        $file = fn (Get $get) => in_array($get('source'), ['wxr', 'blogger_xml'], true);

        return $schema->statePath('data')->components([
            Section::make($t('source'))->schema([
                Radio::make('source')->hiddenLabel()->options([
                    'wxr' => $t('source_wxr'),
                    'wp_url' => $t('source_wp_url'),
                    'blogger_xml' => $t('source_blogger_xml'),
                    'blogger_url' => $t('source_blogger_url'),
                ])->descriptions([
                    'wxr' => $t('source_wxr_help'),
                    'wp_url' => $t('source_wp_url_help'),
                    'blogger_xml' => $t('source_blogger_xml_help'),
                    'blogger_url' => $t('source_blogger_url_help'),
                ])->required()->live(),
                FileUpload::make('file')->label($t('file'))->disk('local')->directory('qalam-import')->maxSize(102400)
                    ->acceptedFileTypes(['text/xml', 'application/xml', 'application/rss+xml', 'application/atom+xml', 'text/plain'])
                    ->required($file)->visible($file),
                TextInput::make('url')->label($t('url'))->url()->placeholder('https://example.com')->extraInputAttributes(['dir' => 'ltr'])
                    ->required(fn (Get $get) => ! in_array($get('source'), ['wxr', 'blogger_xml'], true))
                    ->visible(fn (Get $get) => ! in_array($get('source'), ['wxr', 'blogger_xml'], true)),
            ]),
            Section::make($t('options'))->columns(3)->schema([
                Select::make('locale')->label($t('language'))->options(collect(config('qalam.locales'))->map(fn ($l) => $l['name'])->all())->required()->native(false),
                Toggle::make('pages')->label($t('opt_pages')),
                Toggle::make('drafts')->label($t('opt_drafts')),
                Toggle::make('images')->label($t('opt_images'))->helperText($t('opt_images_help')),
                Toggle::make('redirects')->label($t('opt_redirects'))->helperText($t('opt_redirects_help')),
                Toggle::make('authors')->label($t('opt_authors'))->helperText($t('opt_authors_help'))->visible(fn (\Filament\Schemas\Components\Utilities\Get $get) => $get('source') === 'wxr'),
                Toggle::make('comments')->label($t('opt_comments'))->helperText($t('opt_comments_help')),
                Toggle::make('menus')->label($t('opt_menus'))->helperText($t('opt_menus_help'))->visible(fn (\Filament\Schemas\Components\Utilities\Get $get) => $get('source') === 'wxr'),
            ]),
        ]);
    }

    public function import(): void
    {
        abort_unless(static::canAccess(), 403);

        $state = $this->form->getState();
        $source = (string) $state['source'];
        $path = isset($state['file']) && $state['file'] ? Storage::disk('local')->path($state['file']) : null;
        $url = rtrim((string) ($state['url'] ?? ''), '/');
        $run = Run::query()->create(['source' => $source, 'origin' => $path ? basename($path) : $url, 'user_id' => auth()->id()]);
        $options = array_merge($state, ['author_id' => auth()->id()]);

        try {
            $items = match ($source) {
                'wxr' => Wxr::items($path),
                'blogger_xml' => BloggerXml::items($path),
                'wp_url' => WordPressApi::items($url, (bool) $state['pages']),
                'blogger_url' => BloggerApi::items($url, (bool) $state['pages']),
            };

            $importer = new Importer($run, $options);
            $run = $importer->run($items);

            if ($source === 'wxr' && ! empty($state['menus']) && $run->status === 'done') {
                try {
                    $importer->menus(Wxr::menus($path));
                } catch (Throwable $e) {
                    $run->line($e->getMessage());
                    $run->save();
                }
            }
        } catch (Throwable $e) {
            $run->status = 'failed';
            $run->line($e->getMessage());
            $run->save();
        } finally {
            if ($path) {
                @unlink($path);
            }
        }

        if ($run->status === 'done') {
            MediaQueue::tick(5);
            Notification::make()->title(__('qalam-import::messages.done'))->body(__('qalam-import::messages.done_detail', array_map('strval', (array) $run->counts)))->success()->persistent()->send();
        } else {
            Notification::make()->title(__('qalam-import::messages.failed'))->body((string) $run->log)->danger()->persistent()->send();
        }

        $this->form->fill(array_merge($state, ['file' => null]));
    }

    public function processImages(): void
    {
        abort_unless(static::canAccess(), 403);
        $count = MediaQueue::tick(15);
        Notification::make()->title(__('qalam-import::messages.images_processed', ['count' => $count]))->success()->send();
    }

    public function retryImages(): void
    {
        abort_unless(static::canAccess(), 403);
        MediaTask::query()->where('status', 'failed')->update(['status' => 'pending', 'error' => null]);
    }

    public function runs(): array
    {
        return Run::query()->latest()->limit(10)->get()->map(fn (Run $r) => [
            'date' => qalam_admin_date($r->created_at),
            'source' => __('qalam-import::messages.source_'.$r->source),
            'origin' => (string) $r->origin,
            'status' => $r->status,
            'counts' => (array) $r->counts,
            'log' => (string) $r->log,
        ])->all();
    }

    public function mediaStats(): array
    {
        return [
            'pending' => MediaTask::query()->where('status', 'pending')->count(),
            'done' => MediaTask::query()->where('status', 'done')->count(),
            'failed' => MediaTask::query()->where('status', 'failed')->count(),
        ];
    }
}
