<?php

use App\Filament\Resources\Pages\PageResource;
use App\Filament\Resources\Posts\PostResource;
use App\Models\Post;
use App\Models\PostRevision;
use App\Models\User;
use App\Plugins\PluginManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use QalamSections\Patterns\Pattern;
use QalamSections\Visual\Document;
use QalamSections\Visual\Drafts;
use QalamSections\Visual\Preview;
use QalamSections\Visual\VisualEditor;
use Tests\TestCase;

pest()->extend(TestCase::class)->use(RefreshDatabase::class);

beforeEach(function () {
    expect(app(PluginManager::class)->activate('qalam-sections'))->toBe([]);
});

function visualHero(string $heading, array $extra = []): array
{
    return ['type' => 'customBlock', 'attrs' => ['id' => 'qalam-section-hero', 'config' => ['heading' => $heading, 'layout' => 'center'] + $extra]];
}

function visualText(string $text): array
{
    return ['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => $text]]];
}

function visualDoc(array ...$nodes): array
{
    return ['type' => 'doc', 'content' => $nodes];
}

function visualPage(array $content, array $attributes = []): Post
{
    return Post::factory()->page()->published()->create(['slug' => 'visual-'.uniqid(), 'locale' => 'ar', 'content' => $content] + $attributes);
}

function headings(array $doc): array
{
    return array_map(fn (array $node) => $node['attrs']['config']['heading'] ?? ($node['content'][0]['text'] ?? $node['type']), $doc['content']);
}

it('moves, inserts, duplicates and removes top-level nodes', function () {
    $doc = Document::from(visualDoc(visualHero('أ'), visualText('ب'), visualHero('ج')));

    expect(headings($doc->move(0, 2)->toArray()))->toBe(['ب', 'ج', 'أ'])
        ->and(headings($doc->move(2, 0)->toArray()))->toBe(['ج', 'أ', 'ب'])
        ->and(headings($doc->insert(1, visualHero('جديد'))->toArray()))->toBe(['أ', 'جديد', 'ب', 'ج'])
        ->and(headings($doc->insert(3, visualText('آخر'))->toArray()))->toBe(['أ', 'ب', 'ج', 'آخر'])
        ->and(headings($doc->duplicate(1)->toArray()))->toBe(['أ', 'ب', 'ب', 'ج'])
        ->and(headings($doc->remove(0)->toArray()))->toBe(['ب', 'ج'])
        ->and(headings($doc->toArray()))->toBe(['أ', 'ب', 'ج']);
});

it('drops the anchor from a duplicated block so ids stay unique', function () {
    $doc = Document::from(visualDoc(visualHero('أ', ['anchor' => 'services'])))->duplicate(0);

    expect($doc->config(0)['anchor'])->toBe('services')
        ->and($doc->config(1))->not->toHaveKey('anchor')
        ->and($doc->config(1)['heading'])->toBe('أ');
});

it('hides a block on every device and shows it again', function () {
    $doc = Document::from(visualDoc(visualHero('أ', ['hide_mobile' => true])));

    expect($doc->isHidden(0))->toBeFalse();

    $hidden = $doc->toggleHidden(0);
    expect($hidden->isHidden(0))->toBeTrue()
        ->and($hidden->config(0))->toMatchArray(['hide_mobile' => true, 'hide_tablet' => true, 'hide_desktop' => true, 'heading' => 'أ']);

    $shown = $hidden->toggleHidden(0);
    expect($shown->isHidden(0))->toBeFalse()
        ->and($shown->config(0))->toMatchArray(['hide_mobile' => false, 'hide_tablet' => false, 'hide_desktop' => false]);

    expect(fn () => Document::from(visualDoc(visualText('x')))->toggleHidden(0))->toThrow(InvalidArgumentException::class);
});

it('replaces a block config and refuses bad positions and non-documents', function () {
    $doc = Document::from(visualDoc(visualHero('أ'), visualText('نص طويل')));

    expect($doc->withConfig(0, ['heading' => 'ب'])->config(0))->toBe(['heading' => 'ب'])
        ->and($doc->excerpt(1))->toBe('نص طويل')
        ->and($doc->blockId(0))->toBe('qalam-section-hero')
        ->and($doc->blockId(1))->toBeNull()
        ->and(Document::from(null)->toArray())->toBe(['type' => 'doc', 'content' => []]);

    expect(fn () => $doc->move(0, 2))->toThrow(InvalidArgumentException::class)
        ->and(fn () => $doc->remove(-1))->toThrow(InvalidArgumentException::class)
        ->and(fn () => $doc->insert(5, visualText('x')))->toThrow(InvalidArgumentException::class)
        ->and(fn () => $doc->insert(0, ['attrs' => []]))->toThrow(InvalidArgumentException::class)
        ->and(fn () => $doc->withConfig(1, []))->toThrow(InvalidArgumentException::class)
        ->and(fn () => Document::from('<p>html</p>'))->toThrow(InvalidArgumentException::class);
});

it('reorders, duplicates, hides and deletes nodes without saving until asked', function () {
    $this->actingAs(User::factory()->role('editor')->create());
    $page = visualPage(visualDoc(visualHero('أ'), visualText('ب'), visualHero('ج')));

    $component = Livewire::test(VisualEditor::class, ['record' => $page->id])
        ->assertOk()
        ->call('moveNode', 0, 2)
        ->assertSet('dirty', true)
        ->assertDispatched('qalam-visual-refresh');

    expect(headings($component->get('document')))->toBe(['ب', 'ج', 'أ'])
        ->and(headings($page->fresh()->content))->toBe(['أ', 'ب', 'ج']);

    $component->call('moveUp', 1)->call('duplicateNode', 0)->call('toggleNode', 0)->call('removeNode', 3);
    expect(headings($component->get('document')))->toBe(['ج', 'ج', 'ب'])
        ->and(Document::from($component->get('document'))->isHidden(0))->toBeTrue()
        ->and(Document::from($component->get('document'))->isHidden(1))->toBeFalse();

    $component->call('toggleNode', 2);
    expect(Document::from($component->get('document'))->config(2))->not->toHaveKey('hide_desktop');

    $component->call('moveNode', 0, 9)->call('removeNode', 7);
    expect(headings($component->get('document')))->toBe(['ج', 'ج', 'ب']);
});

it('saves through the model, so a revision is kept and the page shows the new order', function () {
    $this->actingAs(User::factory()->role('editor')->create());
    $page = visualPage(visualDoc(visualHero('الأول'), visualHero('الثاني')));

    Livewire::test(VisualEditor::class, ['record' => $page->id])
        ->call('moveNode', 1, 0)
        ->call('save')
        ->assertSet('dirty', false)
        ->assertNotified();

    $fresh = $page->fresh();
    expect(headings($fresh->content))->toBe(['الثاني', 'الأول'])
        ->and(strpos($fresh->content_html, 'الثاني'))->toBeLessThan(strpos($fresh->content_html, 'الأول'))
        ->and(PostRevision::query()->where('post_id', $page->id)->count())->toBe(1)
        ->and(headings(PostRevision::query()->where('post_id', $page->id)->first()->content))->toBe(['الأول', 'الثاني']);

    $html = $this->get('/'.$page->slug)->assertOk()->getContent();
    expect(strpos($html, 'الثاني'))->toBeLessThan(strpos($html, 'الأول'));
});

it('refuses to save over a version saved elsewhere, and discard loads it', function () {
    $this->actingAs(User::factory()->role('editor')->create());
    $page = visualPage(visualDoc(visualHero('أ'), visualHero('ب')));

    $component = Livewire::test(VisualEditor::class, ['record' => $page->id])->call('removeNode', 0);

    $this->travel(1)->minutes();
    $page->fresh()->update(['content' => visualDoc(visualHero('من المحرر العادي'))]);

    $component->call('save');
    expect(headings($page->fresh()->content))->toBe(['من المحرر العادي']);

    $component->call('discard')->assertSet('dirty', false);
    expect(headings($component->get('document')))->toBe(['من المحرر العادي']);

    $component->call('moveNode', 0, 0)->call('duplicateNode', 0)->call('save');
    expect(headings($page->fresh()->content))->toBe(['من المحرر العادي', 'من المحرر العادي']);
});

it('undoes and redoes structure changes', function () {
    $this->actingAs(User::factory()->role('editor')->create());
    $page = visualPage(visualDoc(visualHero('أ'), visualHero('ب')));

    $component = Livewire::test(VisualEditor::class, ['record' => $page->id])
        ->assertSet('canUndo', false)
        ->call('moveNode', 0, 1)
        ->call('removeNode', 0)
        ->assertSet('canUndo', true);

    expect(headings($component->get('document')))->toBe(['أ']);

    $component->call('undo');
    expect(headings($component->get('document')))->toBe(['ب', 'أ']);

    $component->call('undo')->assertSet('canUndo', false)->assertSet('dirty', false)->assertSet('canRedo', true);
    expect(headings($component->get('document')))->toBe(['أ', 'ب']);

    $component->call('redo');
    expect(headings($component->get('document')))->toBe(['ب', 'أ']);

    $component->call('duplicateNode', 0)->assertSet('canRedo', false);
});

it('adds a section through the block form and its own validation', function () {
    $this->actingAs(User::factory()->role('editor')->create());
    $page = visualPage(visualDoc(visualText('مقدمة'), visualHero('خاتمة')));

    $component = Livewire::test(VisualEditor::class, ['record' => $page->id])
        ->set('newBlock', 'qalam-section-hero')
        ->set('newPosition', 'after:0')
        ->call('addNode')
        ->assertSet('editingBlock', 'qalam-section-hero')
        ->assertSet('insertAt', 1)
        ->set('blockData.heading', '')
        ->call('applyBlock')
        ->assertHasErrors(['blockData.heading']);

    expect(headings($component->get('document')))->toBe(['مقدمة', 'خاتمة']);

    $component->set('blockData.heading', 'قسم جديد')->set('blockData.css_class', 'bad<class')->call('applyBlock')->assertHasErrors(['blockData.css_class']);

    $component->set('blockData.css_class', 'promo  big')->call('applyBlock')->assertHasNoErrors()->assertSet('selected', 1)->assertSet('insertAt', null);

    $doc = Document::from($component->get('document'));
    expect(headings($doc->toArray()))->toBe(['مقدمة', 'قسم جديد', 'خاتمة'])
        ->and($doc->blockId(1))->toBe('qalam-section-hero')
        ->and($doc->config(1)['css_class'])->toBe('promo big');

    $component->set('newBlock', 'qalam-section-nope')->set('newPosition', 'end')->call('addNode')->assertSet('insertAt', null);
    $component->set('newBlock', 'qalam-section-hero')->set('newPosition', 'after:99')->call('addNode')->assertSet('insertAt', null);
});

it('adds a saved section at the chosen position', function () {
    $this->actingAs(User::factory()->role('editor')->create());
    $pattern = Pattern::query()->create(['name' => 'Banner', 'content' => visualDoc(visualHero('محفوظ'))]);
    $page = visualPage(visualDoc(visualHero('أ')));

    $component = Livewire::test(VisualEditor::class, ['record' => $page->id])
        ->set('newBlock', 'saved:'.$pattern->id)
        ->set('newPosition', 'start')
        ->call('addNode')
        ->assertSee('Banner');

    $doc = Document::from($component->get('document'));
    expect($doc->count())->toBe(2)
        ->and($doc->blockId(0))->toBe('qalam-section-saved')
        ->and($doc->config(0))->toBe(['pattern' => $pattern->id]);

    $component->set('newBlock', 'saved:999999')->call('addNode');
    expect(Document::from($component->get('document'))->count())->toBe(2);
});

it('edits a selected block with its own form and validation', function () {
    $this->actingAs(User::factory()->role('editor')->create());
    $page = visualPage(visualDoc(visualText('مقدمة'), visualHero('قديم', ['anchor' => 'top'])));

    $component = Livewire::test(VisualEditor::class, ['record' => $page->id])
        ->call('selectNode', 1)
        ->assertSet('editingBlock', 'qalam-section-hero')
        ->assertSet('blockData.heading', 'قديم')
        ->assertDispatched('qalam-visual-select')
        ->set('blockData.heading', '')
        ->call('applyBlock')
        ->assertHasErrors(['blockData.heading']);

    expect(Document::from($component->get('document'))->config(1)['heading'])->toBe('قديم');

    $component->set('blockData.heading', 'جديد')->set('blockData.anchor', 'Our Services!')->call('applyBlock')->assertHasNoErrors();

    $config = Document::from($component->get('document'))->config(1);
    expect($config['heading'])->toBe('جديد')
        ->and($config['anchor'])->toBe('our-services')
        ->and($page->fresh()->content['content'][1]['attrs']['config']['heading'])->toBe('قديم');

    $component->call('selectNode', 0)->assertSet('editingBlock', null)->assertSet('selected', 0)->assertSee(__('qalam-sections::visual.text_hint'));
});

it('keeps the upload tamper checks: only images on this post or uploaded by the user are accepted', function () {
    \Illuminate\Support\Facades\Storage::fake('uploads');
    \Illuminate\Support\Facades\Storage::disk('uploads')->put('sections/2026/10/mine.jpg', 'x');
    \Illuminate\Support\Facades\Storage::disk('uploads')->put('sections/2026/10/other.jpg', 'x');
    $this->actingAs(User::factory()->role('editor')->create());
    $page = visualPage(visualDoc(visualHero('أ', ['image' => 'sections/2026/10/mine.jpg'])));

    $component = Livewire::test(VisualEditor::class, ['record' => $page->id])->call('selectNode', 0)->call('applyBlock')->assertHasNoErrors();
    expect(Document::from($component->get('document'))->config(0)['image'])->toBe('sections/2026/10/mine.jpg');

    $component->call('selectNode', 0)->set('blockData.image', ['tampered' => 'sections/2026/10/other.jpg'])->call('applyBlock');
    expect(Document::from($component->get('document'))->config(0)['image'] ?? null)->not->toBe('sections/2026/10/other.jpg');
});

it('lets authors use the visual editor only on their own posts', function () {
    $author = User::factory()->role('author')->create();
    $mine = Post::factory()->create(['author_id' => $author->id, 'content' => visualDoc(visualHero('مقالتي'))]);
    $other = Post::factory()->create(['content' => visualDoc(visualHero('مقالة غيري'))]);
    $page = visualPage(visualDoc(visualHero('صفحة')));

    $this->actingAs($author);
    $this->get(VisualEditor::urlFor($mine))->assertOk()->assertSee('مقالتي');
    $this->get(VisualEditor::urlFor($other))->assertForbidden();
    $this->get(VisualEditor::urlFor($page))->assertForbidden();

    $this->get(route('qalam-sections.visual.preview', ['post' => $mine->id]))->assertOk();
    $this->get(route('qalam-sections.visual.preview', ['post' => $other->id]))->assertForbidden();
    $this->get(route('qalam-sections.visual.preview', ['post' => $page->id]))->assertForbidden();
});

it('redirects guests to the admin login', function () {
    $page = visualPage(visualDoc(visualHero('أ')));

    $this->get(VisualEditor::urlFor($page))->assertRedirect();
    $this->get(route('qalam-sections.visual.preview', ['post' => $page->id]))->assertRedirect(filament()->getPanel('admin')->getLoginUrl());
});

it('previews the unsaved document with selection markers, never cached or indexed', function () {
    $editor = User::factory()->role('editor')->create();
    $this->actingAs($editor);
    $page = visualPage(visualDoc(visualText('مقدمة'), visualHero('محفوظ')), ['status' => Post::DRAFT]);

    $component = Livewire::test(VisualEditor::class, ['record' => $page->id])->call('selectNode', 1)->set('blockData.heading', 'غير محفوظ')->call('applyBlock');
    $url = route('qalam-sections.visual.preview', ['post' => $page->id, 'draft' => $component->get('token')]);

    $response = $this->get($url)->assertOk()
        ->assertHeader('X-Frame-Options', 'SAMEORIGIN')
        ->assertHeader('X-Robots-Tag', 'noindex, nofollow');

    $html = $response->getContent();
    expect($response->headers->get('Cache-Control'))->toContain('no-store')
        ->and($html)->toContain('<!--'.Preview::START.' 0-->')
        ->toContain('<!--'.Preview::END.' 1-->')
        ->toContain('data-qalam-section="hero"')
        ->toContain('غير محفوظ')
        ->toContain('id="qalam-visual-frame-js"')
        ->toContain('noindex')
        ->and(substr_count($html, 'id="qalam-sections-css"'))->toBe(1)
        ->and(strpos($html, 'qalam:visual-start 1'))->toBeLessThan(strpos($html, 'data-qalam-section="hero"'));

    $other = User::factory()->role('editor')->create();
    $this->actingAs($other)->get($url)->assertOk()->assertDontSee('غير محفوظ')->assertSee('محفوظ');
});

it('keeps drafts per user', function () {
    Drafts::put(1, 5, str_repeat('a', 32), visualDoc(visualHero('x')));

    expect(Drafts::get(1, 5, str_repeat('a', 32)))->not->toBeNull()
        ->and(Drafts::get(2, 5, str_repeat('a', 32)))->toBeNull()
        ->and(Drafts::get(1, 6, str_repeat('a', 32)))->toBeNull()
        ->and(Drafts::get(1, 5, '../x'))->toBeNull();
});

it('links the visual editor from the edit screens and lists', function () {
    $this->actingAs(User::factory()->role('admin')->create());
    $page = visualPage(visualDoc(visualHero('أ')));
    $post = Post::factory()->create(['content' => visualDoc(visualHero('ب'))]);

    $this->get(PageResource::getUrl('edit', ['record' => $page]))->assertOk()->assertSee(VisualEditor::urlFor($page), false);
    $this->get(PostResource::getUrl('edit', ['record' => $post]))->assertOk()->assertSee(VisualEditor::urlFor($post), false);
    $this->get(PageResource::getUrl('index'))->assertOk()->assertSee(VisualEditor::urlFor($page), false);
    $this->get(PageResource::getUrl('create'))->assertOk()->assertDontSee(__('qalam-sections::visual.open_help'));
});

it('refuses to save a published post for a user who may edit it but not publish it', function () {
    $this->actingAs(User::factory()->role('editor')->create());
    $page = visualPage(visualDoc(visualHero('منشور')));
    Illuminate\Support\Facades\Gate::before(fn ($user, string $ability) => $ability === 'publish' ? false : null);

    Livewire::test(VisualEditor::class, ['record' => $page->id])->call('duplicateNode', 0)->call('save')->assertForbidden();

    expect(headings($page->fresh()->content))->toBe(['منشور']);

    $draft = visualPage(visualDoc(visualHero('مسودة')), ['status' => Post::DRAFT]);
    Livewire::test(VisualEditor::class, ['record' => $draft->id])->call('duplicateNode', 0)->call('save')->assertOk();
    expect(headings($draft->fresh()->content))->toBe(['مسودة', 'مسودة']);
});

it('drops the previous draft when the editor is opened again', function () {
    $editor = User::factory()->role('editor')->create();
    $this->actingAs($editor);
    $page = visualPage(visualDoc(visualHero('أ')));

    $first = Livewire::test(VisualEditor::class, ['record' => $page->id])->call('duplicateNode', 0);
    $token = $first->get('token');
    expect(Drafts::get($editor->id, $page->id, $token))->not->toBeNull();

    $second = Livewire::test(VisualEditor::class, ['record' => $page->id]);
    expect($second->get('token'))->not->toBe($token)
        ->and(Drafts::get($editor->id, $page->id, $token))->toBeNull()
        ->and(Drafts::history($editor->id, $page->id, $token))->toBe(['undo' => [], 'redo' => []]);
});

it('cancels a pending insert when the structure changes, so the new block never lands in the wrong place', function () {
    $this->actingAs(User::factory()->role('editor')->create());
    $page = visualPage(visualDoc(visualText('أ'), visualText('ب')));

    Livewire::test(VisualEditor::class, ['record' => $page->id])
        ->set('newBlock', 'qalam-section-hero')
        ->set('newPosition', 'after:1')
        ->call('addNode')
        ->assertSet('insertAt', 2)
        ->call('removeNode', 0)
        ->assertSet('insertAt', null)
        ->assertSet('editingBlock', null);
});
