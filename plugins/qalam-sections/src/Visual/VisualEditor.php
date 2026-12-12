<?php

namespace QalamSections\Visual;

use App\Filament\Resources\Pages\PageResource;
use App\Filament\Resources\Posts\PostResource;
use App\Models\Post;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Panel;
use Filament\Schemas\Schema;
use Filament\Support\Enums\Width;
use Illuminate\Contracts\Support\Htmlable;
use InvalidArgumentException;
use Livewire\Attributes\Locked;
use QalamSections\Blocks\SavedSectionBlock;
use QalamSections\Patterns\Pattern;
use QalamSections\Templates\Library;

/**
 * Visual editor for a post or page: the theme's real front end in a frame, the page's top-level
 * nodes in a side panel (reorder, add, duplicate, hide, delete, undo and redo) and each block's own
 * form for its settings. The document lives here until "Save" writes it through the Post model, so
 * revisions, the page cache and publishing rules work as they do in the normal editor.
 */
class VisualEditor extends Page
{
    protected static ?string $slug = 'qalam-sections/visual/{record}';

    protected static bool $shouldRegisterNavigation = false;

    protected string $view = 'qalam-sections::visual.editor';

    protected Width|string|null $maxContentWidth = Width::Full;

    #[Locked]
    public int $postId = 0;

    #[Locked]
    public array $document = [];

    #[Locked]
    public string $token = '';

    #[Locked]
    public string $savedHash = '';

    #[Locked]
    public string $baseVersion = '';

    #[Locked]
    public bool $dirty = false;

    #[Locked]
    public ?int $selected = null;

    #[Locked]
    public ?string $editingBlock = null;

    #[Locked]
    public ?int $insertAt = null;

    #[Locked]
    public int $revision = 0;

    #[Locked]
    public bool $canUndo = false;

    #[Locked]
    public bool $canRedo = false;

    #[Locked]
    public string $announcement = '';

    public ?array $blockData = [];

    public string $newBlock = '';

    public string $newPosition = 'end';

    public string $newTemplate = '';

    private ?Post $cachedPost = null;

    public static function getRelativeRouteName(Panel $panel): string
    {
        return 'qalam-sections.visual';
    }

    public static function canAccess(): bool
    {
        $user = auth()->user();

        return $user !== null && ($user->can('posts.edit_own') || $user->can('posts.edit_any') || $user->can('pages.manage'));
    }

    public static function urlFor(Post $post): string
    {
        return static::getUrl(['record' => $post->getKey()]);
    }

    public function mount(int|string $record): void
    {
        abort_unless(is_numeric($record), 404);
        $this->postId = (int) $record;
        $post = $this->post();

        try {
            $document = Document::from($post->content);
        } catch (InvalidArgumentException) {
            Notification::make()->title(__('qalam-sections::visual.unsupported'))->danger()->send();
            $this->redirect($this->editUrl($post));

            return;
        }

        $this->token = Drafts::start($this->userId(), $this->postId);
        $this->load($post, $document, refresh: false);
    }

    public function getTitle(): string|Htmlable
    {
        return __('qalam-sections::visual.title', ['title' => $this->post()->title]);
    }

    public function getBreadcrumbs(): array
    {
        $post = $this->post();

        return [$this->editUrl($post) => $post->title, __('qalam-sections::visual.name')];
    }

    protected function getHeaderActions(): array
    {
        $t = fn (string $key) => __('qalam-sections::visual.'.$key);

        return [
            Action::make('undo')->label($t('undo'))->icon('heroicon-o-arrow-uturn-left')->color('gray')
                ->disabled(fn () => ! $this->canUndo)->action(fn () => $this->undo()),
            Action::make('redo')->label($t('redo'))->icon('heroicon-o-arrow-uturn-right')->color('gray')
                ->disabled(fn () => ! $this->canRedo)->action(fn () => $this->redo()),
            Action::make('discard')->label($t('discard'))->color('gray')->disabled(fn () => ! $this->dirty)
                ->requiresConfirmation()->modalDescription($t('discard_confirm'))->action(fn () => $this->discard()),
            Action::make('normalEditor')->label($t('normal_editor'))->icon('heroicon-o-pencil-square')->color('gray')
                ->url(fn () => $this->editUrl($this->post())),
            Action::make('save')->label($t('save'))->icon('heroicon-o-check')->disabled(fn () => ! $this->dirty || ! $this->canSave($this->post()))
                ->action(fn () => $this->save())->keyBindings(['mod+s']),
        ];
    }

    public function blockForm(Schema $schema): Schema
    {
        $schema = $schema->statePath('blockData')->model($this->postId > 0 ? $this->post() : Post::class);
        $block = Blocks::find($this->editingBlock);

        if ($block === null) {
            return $schema->components([]);
        }

        return $block::configureEditorAction(Action::make('qalamVisualBlock'))->getSchema($schema) ?? $schema->components([]);
    }

    public function moveNode(int $from, int $to): void
    {
        $moved = $this->change(fn (Document $doc) => $doc->move($from, $to), function () use ($from, $to) {
            if ($this->selected === $from) {
                return $to;
            }

            if ($this->selected === null) {
                return null;
            }

            $shift = $from < $this->selected && $to >= $this->selected ? -1 : ($from > $this->selected && $to <= $this->selected ? 1 : 0);

            return $this->selected + $shift;
        });

        if ($moved) {
            $this->announce('moved', $to);
        }
    }

    public function moveUp(int $index): void
    {
        $this->moveNode($index, $index - 1);
    }

    public function moveDown(int $index): void
    {
        $this->moveNode($index, $index + 1);
    }

    public function duplicateNode(int $index): void
    {
        if ($this->change(fn (Document $doc) => $doc->duplicate($index), fn () => $this->selected !== null && $this->selected > $index ? $this->selected + 1 : $this->selected)) {
            $this->announce('duplicated', $index + 1);
        }
    }

    public function removeNode(int $index): void
    {
        $removed = $this->change(fn (Document $doc) => $doc->remove($index), function () use ($index) {
            if ($this->selected === $index) {
                $this->closeBlock();

                return null;
            }

            return $this->selected !== null && $this->selected > $index ? $this->selected - 1 : $this->selected;
        });

        if ($removed) {
            $this->announce('removed', $index);
        }
    }

    public function toggleNode(int $index): void
    {
        $document = $this->doc();

        if ($index < 0 || $index >= $document->count() || ! Blocks::hideable($document->blockId($index))) {
            return;
        }

        if ($this->change(fn (Document $doc) => $doc->toggleHidden($index))) {
            $this->announce($this->doc()->isHidden($index) ? 'now_hidden' : 'now_shown', $index);
        }

        if ($this->selected === $index && $this->editingBlock !== null) {
            $this->fillBlockForm($this->doc()->config($index));
        }
    }

    public function selectNode(int $index): void
    {
        $this->authorizePost();
        $document = $this->doc();

        if ($index < 0 || $index >= $document->count()) {
            return;
        }

        $this->selected = $index;
        $this->insertAt = null;
        $id = $document->blockId($index);
        $this->editingBlock = Blocks::find($id) !== null ? $id : null;
        $this->fillBlockForm($this->editingBlock !== null ? $document->config($index) : []);
        $this->dispatch('qalam-visual-select', index: $index);
    }

    /** The picker's buttons: the chosen section's form opens for the position chosen above them. */
    public function pick(string $type): void
    {
        $this->newBlock = $type;
        $this->addNode();
    }

    public function addNode(): void
    {
        $this->authorizePost();
        $document = $this->doc();
        $position = $this->position($document);

        if ($position === null) {
            return;
        }

        if (str_starts_with($this->newBlock, 'saved:')) {
            $pattern = (int) substr($this->newBlock, 6);

            if (! Pattern::query()->whereKey($pattern)->exists() || Blocks::find(SavedSectionBlock::getId()) === null) {
                return;
            }

            $this->change(fn (Document $doc) => $doc->insert($position, Document::block(SavedSectionBlock::getId(), ['pattern' => $pattern])), fn () => $position);
            $this->selectNode($position);

            return;
        }

        if (! array_key_exists($this->newBlock, Blocks::addable())) {
            return;
        }

        $this->selected = null;
        $this->insertAt = $position;
        $this->editingBlock = $this->newBlock;
        $this->fillBlockForm([]);
        $this->dispatch('qalam-visual-select', index: null);
    }

    public function insertTemplate(): void
    {
        $this->authorizePost();
        $content = Library::content($this->newTemplate, $this->post()->locale);

        try {
            $after = $content === null ? null : $this->doc()->append($content['content']);
        } catch (InvalidArgumentException) {
            $after = null;
        }

        if ($after === null) {
            Notification::make()->title(__('qalam-sections::templates.insert_failed'))->body(__('qalam-sections::templates.insert_failed_help'))->danger()->send();

            return;
        }

        $this->closeBlock();
        $this->change(fn () => $after);
        $this->newTemplate = '';
    }

    /** Validates the block's own form (with its upload checks) and puts its settings into the document. */
    public function applyBlock(): void
    {
        $this->authorizePost();

        if (Blocks::find($this->editingBlock) === null || ($this->insertAt === null && $this->selected === null)) {
            return;
        }

        $config = $this->blockForm->getState();

        if ($this->insertAt !== null) {
            $position = min($this->insertAt, $this->doc()->count());
            $id = $this->editingBlock;
            $this->insertAt = null;
            $this->change(fn (Document $doc) => $doc->insert($position, Document::block($id, $config)), fn () => $position);
        } else {
            $index = $this->selected;

            if ($this->doc()->blockId($index) !== $this->editingBlock) {
                return;
            }

            $this->change(fn (Document $doc) => $doc->withConfig($index, $config));
        }

        $this->fillBlockForm($config);
        $this->dispatch('qalam-visual-select', index: $this->selected);
    }

    public function closeBlock(): void
    {
        $this->selected = null;
        $this->insertAt = null;
        $this->editingBlock = null;
        $this->blockData = [];
        $this->cacheSchema('blockForm');
        $this->dispatch('qalam-visual-select', index: null);
    }

    public function undo(): void
    {
        $this->travel('undo', 'redo');
    }

    public function redo(): void
    {
        $this->travel('redo', 'undo');
    }

    public function save(): void
    {
        $this->authorizePost();
        $post = $this->post();
        abort_unless($this->canSave($post), 403);

        if ($this->version($post) !== $this->baseVersion) {
            Notification::make()->title(__('qalam-sections::visual.changed_elsewhere'))->body(__('qalam-sections::visual.changed_elsewhere_help'))->danger()->persistent()->send();

            return;
        }

        $post->content = $this->document;
        $post->save();

        $this->cachedPost = null;
        $fresh = $this->post();
        $this->savedHash = Document::from($fresh->content)->hash();
        $this->baseVersion = $this->version($fresh);
        $this->dirty = $this->doc()->hash() !== $this->savedHash;

        Notification::make()->title(__('qalam-sections::visual.saved'))->success()->send();
    }

    public function discard(): void
    {
        $this->cachedPost = null;
        $post = $this->post();

        try {
            $document = Document::from($post->content);
        } catch (InvalidArgumentException) {
            $this->redirect($this->editUrl($post));

            return;
        }

        $this->closeBlock();
        $this->load($post, $document);
    }

    protected function getViewData(): array
    {
        $document = $this->doc();
        $nodes = [];

        foreach ($document->nodes() as $index => $node) {
            $id = $document->blockId($index);
            $nodes[] = [
                'index' => $index,
                'block' => $id !== null,
                'label' => Blocks::label($document, $index),
                'type' => $id !== null ? null : Blocks::typeLabel($node),
                'hidden' => $document->isHidden($index),
                'hideable' => Blocks::hideable($id),
                'editable' => Blocks::find($id) !== null,
            ];
        }

        return [
            'nodes' => $nodes,
            'picker' => $picker = Blocks::picker(),
            'pickerSearch' => array_merge([], ...array_column($picker, 'search')),
            'templates' => Library::options(app()->getLocale()),
            'templateNote' => Library::fallbackNote($this->post()->locale),
            'previewUrl' => route('qalam-sections.visual.preview', ['post' => $this->postId, 'draft' => $this->token], false),
            'editingLabel' => ($block = Blocks::find($this->editingBlock)) !== null ? $block::getLabel() : null,
            'editUrl' => $this->editUrl($this->post()),
        ];
    }

    private function change(callable $operation, ?callable $selection = null): bool
    {
        $this->authorizePost();
        $before = $this->doc();

        try {
            $after = $operation($before);
        } catch (InvalidArgumentException) {
            return false;
        }

        $history = Drafts::history($this->userId(), $this->postId, $this->token);
        $history['undo'][] = $before->toArray();

        if ($this->insertAt !== null) {
            $this->closeBlock();
        }

        $this->selected = $selection !== null ? $selection() : $this->selected;
        $this->commit($after, $history['undo'], []);

        return true;
    }

    /** What just happened to the list, in words, for screen readers (the list itself is redrawn). */
    private function announce(string $key, int $index): void
    {
        $this->announcement = __('qalam-sections::visual.announce.'.$key, ['position' => $index + 1, 'count' => $this->doc()->count()]);
    }

    private function travel(string $from, string $to): void
    {
        $this->authorizePost();
        $history = Drafts::history($this->userId(), $this->postId, $this->token);

        if ($history[$from] === []) {
            return;
        }

        $target = array_pop($history[$from]);
        $history[$to][] = $this->document;

        try {
            $document = Document::from($target);
        } catch (InvalidArgumentException) {
            return;
        }

        $this->closeBlock();
        $this->commit($document, $history['undo'], $history['redo']);
    }

    private function commit(Document $document, array $undo, array $redo): void
    {
        $this->document = $document->toArray();
        Drafts::putHistory($this->userId(), $this->postId, $this->token, $undo, $redo);
        $this->canUndo = $undo !== [];
        $this->canRedo = $redo !== [];
        $this->dirty = $document->hash() !== $this->savedHash;
        $this->publish();
    }

    private function load(Post $post, Document $document, bool $refresh = true): void
    {
        $this->document = $document->toArray();
        $this->savedHash = $document->hash();
        $this->baseVersion = $this->version($post);
        $this->dirty = false;
        $this->canUndo = false;
        $this->canRedo = false;
        Drafts::putHistory($this->userId(), $this->postId, $this->token, [], []);
        $this->publish($refresh);
    }

    private function publish(bool $refresh = true): void
    {
        Drafts::put($this->userId(), $this->postId, $this->token, $this->document);
        $this->revision++;

        if ($refresh) {
            $this->dispatch('qalam-visual-refresh', revision: $this->revision, selected: $this->selected, dirty: $this->dirty);
        }
    }

    private function fillBlockForm(array $config): void
    {
        $this->blockData = [];
        $this->cacheSchema('blockForm');

        if ($this->editingBlock !== null) {
            $this->blockForm->fill($config);
        }
    }

    private function position(Document $document): ?int
    {
        if ($this->newPosition === 'start') {
            return 0;
        }

        if ($this->newPosition === 'end') {
            return $document->count();
        }

        if (preg_match('/^after:(\d+)$/', $this->newPosition, $m) && (int) $m[1] < $document->count()) {
            return (int) $m[1] + 1;
        }

        return null;
    }

    private function doc(): Document
    {
        return Document::from($this->document);
    }

    private function post(): Post
    {
        if ($this->cachedPost === null) {
            $post = Post::query()->find($this->postId);
            abort_if($post === null, 404);
            abort_unless(auth()->user()?->can('update', $post), 403);
            $this->cachedPost = $post;
        }

        return $this->cachedPost;
    }

    private function canSave(Post $post): bool
    {
        return $post->status !== Post::PUBLISHED || (auth()->user()?->can('publish', [Post::class, $post, $post->type]) ?? false);
    }

    private function authorizePost(): void
    {
        $this->cachedPost = null;
        $this->post();
    }

    private function userId(): int
    {
        return (int) auth()->id();
    }

    private function version(Post $post): string
    {
        return (string) $post->getRawOriginal('updated_at');
    }

    private function editUrl(Post $post): string
    {
        return ($post->type === Post::TYPE_PAGE ? PageResource::class : PostResource::class)::getUrl('edit', ['record' => $post]);
    }
}
