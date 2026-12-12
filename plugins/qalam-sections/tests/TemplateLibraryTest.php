<?php

use App\Filament\Resources\Pages\PageResource;
use App\Filament\Resources\Pages\Pages\CreatePage;
use App\Models\Post;
use App\Models\User;
use App\Plugins\PluginManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use QalamSections\Patterns\Pattern;
use QalamSections\Patterns\Templates;
use QalamSections\Templates\Gallery;
use QalamSections\Templates\Library;
use QalamSections\Visual\Blocks;
use QalamSections\Visual\Document;
use QalamSections\Visual\VisualEditor;
use Tests\TestCase;

pest()->extend(TestCase::class)->use(RefreshDatabase::class);

beforeEach(function () {
    Storage::fake('uploads');
    expect(app(PluginManager::class)->activate('qalam-sections'))->toBe([]);
});

function tplLibStrings(mixed $value): array
{
    if (is_string($value)) {
        return [$value];
    }

    return is_array($value) ? array_merge([], ...array_values(array_map('tplLibStrings', $value))) : [];
}

function tplLibList(array $value): array
{
    $keys = array_keys($value);
    $generated = $keys !== [] && array_filter($keys, fn ($key) => is_int($key) || preg_match('/^[0-9a-f]{8}-[0-9a-f-]{27}$/i', (string) $key)) === $keys;

    return $generated ? array_values($value) : $value;
}

function tplLibMismatches(mixed $expected, mixed $actual, string $path = ''): array
{
    if (is_array($expected)) {
        if (! is_array($actual)) {
            return [$path];
        }

        $expected = tplLibList($expected);
        $actual = tplLibList($actual);
        $found = [];

        foreach ($expected as $key => $value) {
            $found = [...$found, ...tplLibMismatches($value, $actual[$key] ?? null, $path.'.'.$key)];
        }

        return $found;
    }

    if (is_bool($expected)) {
        return (bool) $actual === $expected ? [] : [$path];
    }

    return (string) $actual === (string) $expected ? [] : [$path];
}

function tplLibPage(array $content, string $locale, string $status = Post::PUBLISHED): Post
{
    return Post::factory()->page()->create(['slug' => 'tpl-'.uniqid(), 'locale' => $locale, 'content' => $content, 'status' => $status, 'published_at' => now()->subMinute()]);
}

function tplLibHero(string $heading): array
{
    return Document::block('qalam-section-hero', ['heading' => $heading, 'layout' => 'center']);
}

const TPL_LIB_KEYS = ['landing', 'product-launch', 'pricing', 'app-download', 'about', 'services', 'portfolio', 'contact', 'event', 'coming-soon', 'faq', 'thank-you'];

dataset('tplLibTemplates', TPL_LIB_KEYS);

dataset('tplLibLocales', ['ar', 'en']);

it('ships about twelve templates in known categories, each with its own definition', function () {
    expect(count(Library::TEMPLATES))->toBeGreaterThanOrEqual(12)
        ->and(array_keys(Library::TEMPLATES))->toBe(TPL_LIB_KEYS)
        ->and(array_values(array_unique(array_values(Library::TEMPLATES))))->toEqualCanonicalizing(Library::CATEGORIES);

    foreach (array_keys(Library::TEMPLATES) as $key) {
        expect($key)->toMatch('/^[a-z-]+$/')
            ->and(is_file(dirname(__DIR__).'/resources/templates/'.$key.'.php'))->toBeTrue();
    }

    expect(Library::has('../landing'))->toBeFalse()
        ->and(Library::has('landing.php'))->toBeFalse()
        ->and(Library::has(null))->toBeFalse()
        ->and(Library::content('../landing'))->toBeNull()
        ->and(Library::content('nope'))->toBeNull()
        ->and(Library::keyFrom('builtin:nope'))->toBeNull()
        ->and(Library::keyFrom('builtin:faq'))->toBe('faq');
});

it('has Arabic and English text for every key', function () {
    $ar = Arr::dot(trans('qalam-sections::templates', [], 'ar'));
    $en = Arr::dot(trans('qalam-sections::templates', [], 'en'));

    expect(array_keys($ar))->toEqualCanonicalizing(array_keys($en));

    foreach (['ar' => $ar, 'en' => $en] as $locale => $lines) {
        foreach ($lines as $id => $line) {
            expect(is_string($line) && trim($line) !== '')->toBeTrue($locale.': '.$id);
        }
    }

    foreach (array_keys(Library::TEMPLATES) as $key) {
        expect(array_key_exists('items.'.$key.'.name', $ar))->toBeTrue($key)
            ->and(array_key_exists('items.'.$key.'.description', $ar))->toBeTrue($key);
    }

    foreach (Library::CATEGORIES as $category) {
        expect(array_key_exists('categories.'.$category, $ar))->toBeTrue($category);
    }

    foreach ($ar as $id => $line) {
        if (str_starts_with($id, 'items.') && ! preg_match('/\.(value|price|c\d+_type)$/', $id) && ! preg_match('/@|^[\d\s+]+$/', $line)) {
            expect($line)->toMatch('/\p{Arabic}/u', $id);
        }
    }
});

it('resolves every text of a template in the requested language', function (string $key, string $locale) {
    $content = Library::content($key, $locale);
    $strings = tplLibStrings($content);

    expect($content['type'])->toBe('doc')
        ->and(count($content['content']))->toBeGreaterThanOrEqual(3);

    foreach ($strings as $string) {
        expect($string)->not->toContain('qalam-sections::')->not->toMatch('#^https?://#i');
    }

    foreach ($content['content'] as $node) {
        expect(Document::isBlock($node))->toBeTrue()
            ->and(Blocks::find($node['attrs']['id']))->not->toBeNull()
            ->and($node['attrs']['config'])->not->toHaveKeys(['image', 'bg_image', 'logos']);
    }

    $arabic = count(array_filter($strings, fn (string $s) => preg_match('/\p{Arabic}/u', $s) === 1));
    expect($arabic > 10)->toBe($locale === 'ar');
})->with('tplLibTemplates')->with('tplLibLocales');

it('passes each block\'s own editor form without errors or changes', function (string $key, string $locale) {
    $this->actingAs(User::factory()->role('editor')->create());
    $content = Library::content($key, $locale);
    $page = tplLibPage($content, $locale, Post::DRAFT);

    $component = Livewire::test(VisualEditor::class, ['record' => $page->id])->assertOk();

    foreach ($content['content'] as $index => $node) {
        $component->call('selectNode', $index)
            ->assertSet('editingBlock', $node['attrs']['id'])
            ->call('applyBlock')
            ->assertHasNoErrors();

        $config = Document::from($component->get('document'))->config($index);

        expect(tplLibMismatches($node['attrs']['config'], $config))->toBe([], $key.' node '.$index);
    }
})->with('tplLibTemplates')->with('tplLibLocales');

it('renders on the site in both languages', function (string $key, string $locale) {
    $content = Library::content($key, $locale);
    $page = tplLibPage($content, $locale);

    expect($page->content_html)->not->toBeNull()->toContain('data-qalam-section');

    $html = $this->get('/'.$page->slug)->assertOk()->getContent();
    $first = $content['content'][0]['attrs']['config']['heading'];

    expect($html)->toContain(e($first))
        ->and(substr_count($html, 'id="qalam-sections-css"'))->toBe(1)
        ->and(substr_count($html, 'data-qalam-section='))->toBeGreaterThanOrEqual(count($content['content']))
        ->and($html)->not->toContain('<img src=""');
})->with('tplLibTemplates')->with('tplLibLocales');

it('creates a draft page from a template and opens it in the visual editor', function () {
    $admin = User::factory()->role('admin')->create();
    $this->actingAs($admin);

    Livewire::test(Gallery::class)
        ->assertOk()
        ->assertSet('locale', 'ar')
        ->assertSee(Library::name('landing', 'ar'))
        ->assertSee(route('qalam-sections.templates.preview', ['key' => 'landing', 'locale' => 'ar'], false), false)
        ->call('createPage', 'landing')
        ->assertNotified()
        ->assertRedirect(VisualEditor::urlFor(Post::query()->latest('id')->firstOrFail()));

    $page = Post::query()->latest('id')->firstOrFail();

    expect($page->type)->toBe(Post::TYPE_PAGE)
        ->and($page->status)->toBe(Post::DRAFT)
        ->and($page->locale)->toBe('ar')
        ->and($page->author_id)->toBe($admin->id)
        ->and($page->title)->toBe(Library::name('landing', 'ar'))
        ->and($page->content)->toBe(Library::content('landing', 'ar'))
        ->and($page->content_html)->toContain('data-qalam-section="hero"');

    Livewire::test(Gallery::class)->set('locale', 'en')->call('createPage', 'contact');
    $english = Post::query()->latest('id')->firstOrFail();

    expect($english->locale)->toBe('en')
        ->and($english->direction)->toBe('ltr')
        ->and($english->status)->toBe(Post::DRAFT)
        ->and($english->content)->toBe(Library::content('contact', 'en'));

    $this->get(VisualEditor::urlFor($english))->assertOk();
    $this->get('/'.$english->slug)->assertNotFound();

    $count = Post::query()->count();
    Livewire::test(Gallery::class)->set('locale', 'xx')->assertSet('locale', 'ar')->call('createPage', '../landing')->assertNotFound();
    Livewire::test(Gallery::class)->call('createPage', 'nope')->assertNotFound();
    expect(Post::query()->count())->toBe($count);
});

it('refuses the gallery and creating pages without the page permission', function () {
    $this->actingAs(User::factory()->role('author')->create());

    expect(Gallery::canAccess())->toBeFalse()
        ->and(PageResource::canCreate())->toBeFalse();

    $this->get(Gallery::getUrl())->assertForbidden();
    Livewire::test(Gallery::class)->assertForbidden();
    expect(Post::query()->count())->toBe(0);

    auth()->logout();
    $this->get(Gallery::getUrl())->assertRedirect();
});

it('refuses to create a page when the create gate says no, even inside the gallery', function () {
    $this->actingAs(User::factory()->role('editor')->create());
    $component = Livewire::test(Gallery::class)->assertOk();

    Illuminate\Support\Facades\Gate::before(fn ($user, string $ability) => $ability === 'create' ? false : null);

    $component->call('createPage', 'landing')->assertForbidden();
    expect(Post::query()->count())->toBe(0);
});

it('shows the gallery to page managers with every template and its preview', function () {
    $this->actingAs(User::factory()->role('editor')->create());

    $response = $this->get(Gallery::getUrl())->assertOk()->assertSee(__('qalam-sections::templates.title'));

    foreach (array_keys(Library::TEMPLATES) as $key) {
        $response->assertSee(Library::name($key, 'ar'))->assertSee('/qalam-sections/templates/'.$key.'/preview', false);
    }

    foreach (Library::CATEGORIES as $category) {
        $response->assertSee(Library::categoryLabel($category, 'ar'));
    }
});

it('lists built-in and owner templates on the new page form and copies the chosen one', function () {
    $this->actingAs(User::factory()->role('admin')->create());
    app(\App\Core\Settings\Settings::class)->set('languages.enabled', ['ar', 'en']);

    $form = Livewire::test(CreatePage::class)->assertSee(__('qalam-sections::site.start_template'));

    $options = Library::formOptions();
    expect(array_keys($options))->toBe(array_map(fn (string $c) => Library::categoryLabel($c, 'ar'), Library::CATEGORIES))
        ->and(array_merge(...array_values(array_map('array_keys', $options))))->toEqualCanonicalizing(array_map(fn (string $k) => 'builtin:'.$k, array_keys(Library::TEMPLATES)));

    $own = Pattern::query()->create(['name' => 'قالبي الخاص', 'content' => ['type' => 'doc', 'content' => [tplLibHero('من قالبي')]], 'is_template' => true]);
    Pattern::query()->create(['name' => 'ليس قالبًا', 'content' => ['type' => 'doc', 'content' => [tplLibHero('لا')]]]);

    $options = Library::formOptions();
    expect($options[__('qalam-sections::templates.own')])->toBe([$own->id => 'قالبي الخاص'])
        ->and($options[Library::categoryLabel('business', 'ar')])->toHaveKey('builtin:contact');

    expect(Templates::content('builtin:contact', 'ar'))->toBe(Library::content('contact', 'ar'))
        ->and(Templates::content('builtin:contact', 'en'))->toBe(Library::content('contact', 'en'))
        ->and(Templates::content('builtin:nope'))->toBeNull()
        ->and(Templates::content('builtin:../contact'))->toBeNull()
        ->and(Templates::content($own->id))->toBe($own->content);

    $form->fillForm(['qalam_sections_template' => 'builtin:contact'])
        ->assertSchemaStateSet(['content' => Library::content('contact', 'ar')])
        ->fillForm(['locale' => 'en'])
        ->fillForm(['qalam_sections_template' => 'builtin:thank-you'])
        ->assertSchemaStateSet(['content' => Library::content('contact', 'ar')], 'form')
        ->assertActionMounted(\Filament\Actions\Testing\TestAction::make(Templates::CONFIRM)->schemaComponent('qalam_sections_template'))
        ->callMountedAction()
        ->assertSchemaStateSet(['content' => Library::content('thank-you', 'en')])
        ->fillForm(['title' => 'Thanks page', 'status' => Post::DRAFT])
        ->call('create')
        ->assertHasNoFormErrors();

    $page = Post::query()->where('title', 'Thanks page')->firstOrFail();

    expect($page->content)->toBe(Library::content('thank-you', 'en'))
        ->and($page->locale)->toBe('en')
        ->and($page->getAttributes())->not->toHaveKey('qalam_sections_template');

    Livewire::test(CreatePage::class)->fillForm(['qalam_sections_template' => (string) $own->id])->assertSchemaStateSet(['content' => $own->content]);
});

it('previews a template for page managers only, never for guests or unknown keys', function () {
    $url = fn (string $key, array $query = []) => route('qalam-sections.templates.preview', ['key' => $key] + $query);

    $this->get($url('landing'))->assertRedirect(filament()->getPanel('admin')->getLoginUrl());
    $this->get($url('nope'))->assertRedirect(filament()->getPanel('admin')->getLoginUrl());

    $this->actingAs(User::factory()->role('author')->create());
    $this->get($url('landing'))->assertForbidden();

    $this->actingAs(User::factory()->role('editor')->create());
    $this->get($url('nope'))->assertNotFound();
    $this->get('/qalam-sections/templates/..%2Flanding/preview')->assertNotFound();
    $this->get('/qalam-sections/templates/LANDING/preview')->assertNotFound();

    $response = $this->get($url('landing'))->assertOk()
        ->assertHeader('X-Frame-Options', 'SAMEORIGIN')
        ->assertHeader('X-Robots-Tag', 'noindex, nofollow');

    expect($response->headers->get('Cache-Control'))->toContain('no-store')
        ->and($response->getContent())->toContain(e(Library::content('landing', 'ar')['content'][0]['attrs']['config']['heading']))
        ->toContain('data-qalam-section="hero"')
        ->toContain('noindex')
        ->not->toContain('id="qalam-visual-frame-js"');

    $this->get($url('landing', ['locale' => '../x']))->assertOk()->assertSee(Library::content('landing', 'ar')['content'][0]['attrs']['config']['heading']);

    $english = $this->get($url('landing', ['locale' => 'en']))->assertOk()->getContent();
    expect($english)->toContain(e(Library::content('landing', 'en')['content'][0]['attrs']['config']['heading']));
    expect(Post::query()->count())->toBe(0);
});

it('inserts a template at the end of the page in the visual editor as one undoable change', function () {
    $this->actingAs(User::factory()->role('editor')->create());
    $page = tplLibPage(['type' => 'doc', 'content' => [tplLibHero('الأصل')]], 'ar');
    $template = Library::content('thank-you', 'ar')['content'];

    $component = Livewire::test(VisualEditor::class, ['record' => $page->id])
        ->assertSee(__('qalam-sections::templates.insert'))
        ->assertSee(Library::name('thank-you', 'ar'))
        ->assertSet('canUndo', false)
        ->set('newTemplate', 'thank-you')
        ->call('insertTemplate')
        ->assertSet('dirty', true)
        ->assertSet('canUndo', true)
        ->assertSet('newTemplate', '')
        ->assertDispatched('qalam-visual-refresh');

    $doc = Document::from($component->get('document'));
    expect($doc->count())->toBe(1 + count($template))
        ->and($doc->config(0)['heading'])->toBe('الأصل')
        ->and(array_slice($doc->nodes(), 1))->toBe($template)
        ->and($page->fresh()->content['content'])->toHaveCount(1);

    $component->call('undo')->assertSet('canUndo', false)->assertSet('dirty', false)->assertSet('canRedo', true);
    expect(Document::from($component->get('document'))->count())->toBe(1);

    $component->call('redo');
    expect(Document::from($component->get('document'))->count())->toBe(1 + count($template));

    $component->set('newTemplate', '../thank-you')->call('insertTemplate')->set('newTemplate', 'nope')->call('insertTemplate');
    expect(Document::from($component->get('document'))->count())->toBe(1 + count($template));

    $component->call('save')->assertNotified();
    expect($page->fresh()->content['content'])->toHaveCount(1 + count($template));
    $this->get('/'.$page->slug)->assertOk()->assertSee($template[0]['attrs']['config']['heading']);
});

it('uses the page language and keeps anchor ids unique when a template is inserted twice', function () {
    $this->actingAs(User::factory()->role('editor')->create());
    $page = tplLibPage(['type' => 'doc', 'content' => []], 'en');

    $component = Livewire::test(VisualEditor::class, ['record' => $page->id])
        ->set('newTemplate', 'landing')->call('insertTemplate')
        ->set('newTemplate', 'landing')->call('insertTemplate');

    $doc = Document::from($component->get('document'));
    $single = Library::content('landing', 'en')['content'];
    $anchors = array_values(array_filter(array_map(fn (array $node) => $node['attrs']['config']['anchor'] ?? null, $doc->nodes())));

    expect($doc->count())->toBe(2 * count($single))
        ->and($doc->config(0)['heading'])->toBe($single[0]['attrs']['config']['heading'])
        ->and($anchors)->toBe(array_values(array_unique($anchors)))
        ->and($anchors)->toContain('features');

    $component->call('undo');
    expect(Document::from($component->get('document'))->count())->toBe(count($single));

    expect(fn () => Document::from(null)->append([]))->toThrow(InvalidArgumentException::class)
        ->and(fn () => Document::from(null)->append([['attrs' => []]]))->toThrow(InvalidArgumentException::class);
});

it('refuses to insert a template into a post the user may not edit', function () {
    $author = User::factory()->role('author')->create();
    $other = Post::factory()->create(['content' => ['type' => 'doc', 'content' => [tplLibHero('ليست لي')]]]);

    $this->actingAs($author);
    Livewire::test(VisualEditor::class, ['record' => $other->id])->assertForbidden();
    expect($other->fresh()->content['content'])->toHaveCount(1);
});

it('says so when a template cannot be inserted and keeps an open block edit', function () {
    $this->actingAs(User::factory()->role('editor')->create());
    $page = tplLibPage(['type' => 'doc', 'content' => [tplLibHero('الأصل')]], 'ar');

    $component = Livewire::test(VisualEditor::class, ['record' => $page->id])
        ->call('selectNode', 0)
        ->set('blockData.heading', 'تعديل لم يُطبّق')
        ->set('newTemplate', 'nope')
        ->call('insertTemplate')
        ->assertNotified(__('qalam-sections::templates.insert_failed'))
        ->assertSet('editingBlock', 'qalam-section-hero')
        ->assertSet('selected', 0)
        ->assertSet('blockData.heading', 'تعديل لم يُطبّق')
        ->assertSet('dirty', false)
        ->assertSet('canUndo', false);

    expect(Document::from($component->get('document'))->count())->toBe(1);

    $component->set('newTemplate', '')->call('insertTemplate')->assertNotified(__('qalam-sections::templates.insert_failed'));

    $component->set('newTemplate', 'thank-you')->call('insertTemplate')->assertSet('editingBlock', null)->assertSet('dirty', true);
    expect(Document::from($component->get('document'))->count())->toBe(1 + count(Library::content('thank-you', 'ar')['content']));
});

it('tells the user when the page language has no template text and falls back', function () {
    config(['qalam.locales.fr' => ['name' => 'Français', 'dir' => 'ltr']]);
    $this->actingAs(User::factory()->role('admin')->create());
    $note = __('qalam-sections::templates.fallback', ['language' => config('qalam.locales.ar.name')]);

    expect(Library::fallbackNote('fr'))->toBe($note)
        ->and(Library::fallbackNote('ar'))->toBeNull()
        ->and(Library::fallbackNote('en'))->toBeNull()
        ->and(Library::fallbackNote('zz'))->toBeNull()
        ->and(Library::fallbackNote(null))->toBeNull()
        ->and(Library::content('contact', 'fr'))->toBe(Library::content('contact', 'ar'));

    Livewire::test(Gallery::class)
        ->assertDontSee($note)
        ->set('locale', 'fr')
        ->assertSet('locale', 'fr')
        ->assertSee($note)
        ->call('createPage', 'contact');

    $page = Post::query()->latest('id')->firstOrFail();
    expect($page->locale)->toBe('fr')
        ->and($page->status)->toBe(Post::DRAFT)
        ->and($page->content)->toBe(Library::content('contact', 'ar'));

    Livewire::test(CreatePage::class)
        ->assertDontSee($note)
        ->fillForm(['locale' => 'fr'])
        ->assertSee($note)
        ->fillForm(['qalam_sections_template' => 'builtin:thank-you'])
        ->assertSchemaStateSet(['content' => Library::content('thank-you', 'ar')])
        ->fillForm(['locale' => 'en'])
        ->assertDontSee($note);

    Livewire::test(VisualEditor::class, ['record' => $page->id])->assertSee($note);
    Livewire::test(VisualEditor::class, ['record' => tplLibPage(['type' => 'doc', 'content' => []], 'en')->id])->assertDontSee($note);

    $this->get(route('qalam-sections.templates.preview', ['key' => 'contact', 'locale' => 'fr']))->assertOk();
});

it('opens the draft just created instead of making another on repeated clicks', function () {
    $admin = User::factory()->role('admin')->create();
    $this->actingAs($admin);

    Livewire::test(Gallery::class)->call('createPage', 'landing');
    $first = Post::query()->latest('id')->firstOrFail();

    Livewire::test(Gallery::class)->call('createPage', 'landing')->assertRedirect(VisualEditor::urlFor($first));
    Livewire::test(Gallery::class)->call('createPage', 'landing')->assertRedirect(VisualEditor::urlFor($first));
    expect(Post::query()->count())->toBe(1);

    Livewire::test(Gallery::class)->call('createPage', 'contact');
    Livewire::test(Gallery::class)->set('locale', 'en')->call('createPage', 'landing');
    expect(Post::query()->count())->toBe(3);

    $this->actingAs(User::factory()->role('admin')->create());
    Livewire::test(Gallery::class)->call('createPage', 'landing');
    expect(Post::query()->count())->toBe(4);

    $this->actingAs($admin);
    $first->update(['status' => Post::PUBLISHED]);
    Livewire::test(Gallery::class)->call('createPage', 'landing');
    expect(Post::query()->count())->toBe(5);

    $this->travel(Gallery::REPEAT_SECONDS + 1)->seconds();
    Livewire::test(Gallery::class)->call('createPage', 'landing');
    expect(Post::query()->count())->toBe(6);
});

it('numbers the anchors of a template inserted twice and points its own links at them', function () {
    $this->actingAs(User::factory()->role('editor')->create());
    $page = tplLibPage(['type' => 'doc', 'content' => []], 'en');
    $single = Library::content('event', 'en')['content'];
    $size = count($single);

    $component = Livewire::test(VisualEditor::class, ['record' => $page->id])
        ->set('newTemplate', 'event')->call('insertTemplate')
        ->set('newTemplate', 'event')->call('insertTemplate');

    $doc = Document::from($component->get('document'));
    $anchors = fn (int $from) => array_values(array_filter(array_map(fn (int $i) => $doc->config($i)['anchor'] ?? null, range($from, $from + $size - 1))));

    expect(array_slice($doc->nodes(), 0, $size))->toBe($single)
        ->and($anchors(0))->toBe(['schedule', 'register'])
        ->and($anchors($size))->toBe(['schedule-2', 'register-2'])
        ->and($doc->config(0)['primary_url'])->toBe('#register')
        ->and($doc->config(0)['secondary_url'])->toBe('#schedule')
        ->and($doc->config($size)['primary_url'])->toBe('#register-2')
        ->and($doc->config($size)['secondary_url'])->toBe('#schedule-2')
        ->and(array_column($doc->config($size + 5)['plans'], 'button_url'))->toBe(['/', '/', '/']);

    $component->set('newTemplate', 'event')->call('insertTemplate');
    $doc = Document::from($component->get('document'));

    expect($doc->config(2 * $size)['primary_url'])->toBe('#register-3')
        ->and($doc->config(2 * $size)['secondary_url'])->toBe('#schedule-3');

    $mixed = Document::from(['type' => 'doc', 'content' => [Document::block('qalam-section-cta', ['heading' => 'x', 'anchor' => 'top'])]])->append([
        Document::block('qalam-section-hero', ['heading' => '#top', 'primary_url' => '#top', 'secondary_url' => '#other', 'text' => '#top']),
        Document::block('qalam-section-cta', ['heading' => 'y', 'anchor' => 'top']),
        Document::block('qalam-section-buttons', ['buttons' => [['label' => 'a', 'url' => '#top'], ['label' => 'b', 'url' => '#top-2']]]),
    ]);

    expect($mixed->config(1))->toBe(['heading' => '#top', 'primary_url' => '#top-2', 'secondary_url' => '#other', 'text' => '#top'])
        ->and($mixed->config(2)['anchor'])->toBe('top-2')
        ->and(array_column($mixed->config(3)['buttons'], 'url'))->toBe(['#top-2', '#top-2']);
});
