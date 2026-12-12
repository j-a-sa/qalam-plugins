<?php

use App\Core\Content\BlockCategory;
use App\Filament\Resources\Pages\Pages\CreatePage;
use App\Filament\Resources\Posts\BlockPicker;
use App\Models\Post;
use App\Models\User;
use App\Plugins\Hooks;
use App\Plugins\PluginManager;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use QalamSections\Blocks\ComparisonBlock;
use QalamSections\Blocks\FaqBlock;
use QalamSections\Blocks\SavedSectionBlock;
use QalamSections\Faq\Resources\FaqResource;
use QalamSections\Patterns\Pattern;
use QalamSections\Patterns\Resources\PatternResource;
use QalamSections\Patterns\Templates;
use QalamSections\Plugin;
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

afterEach(fn () => Livewire::flushState());

function polishBlock(string $name, array $config): array
{
    return ['type' => 'customBlock', 'attrs' => ['id' => 'qalam-section-'.$name, 'config' => $config]];
}

function polishDoc(array ...$nodes): array
{
    return ['type' => 'doc', 'content' => $nodes];
}

function polishConfirm(): TestAction
{
    return TestAction::make(Templates::CONFIRM)->schemaComponent('qalam_sections_template');
}

function polishPage(array $content): Post
{
    return Post::factory()->page()->published()->create(['slug' => 'polish-'.uniqid(), 'locale' => 'ar', 'content' => $content]);
}

it('sorts every block into a named group in a fixed order, without the old prefix', function () {
    $plugins = app(PluginManager::class);
    $grouped = $plugins->groupedEditorBlocks();
    $labels = array_map(fn (string $category) => BlockCategory::label($category), BlockCategory::ORDER);

    expect(array_keys($grouped))->toBe(array_values(array_intersect($labels, array_keys($grouped))))
        ->and($grouped)->not->toHaveKey(BlockCategory::label(BlockCategory::OTHER))
        ->and(array_merge(...array_values($grouped)))->toEqualCanonicalizing($plugins->editorBlocks())
        ->and($grouped[BlockCategory::label(BlockCategory::LAYOUT)])->toContain(SavedSectionBlock::class)
        ->and($grouped[BlockCategory::label(BlockCategory::MARKETING)])->toContain(ComparisonBlock::class)
        ->and($grouped[BlockCategory::label(BlockCategory::DYNAMIC)])->toContain(FaqBlock::class)
        ->and(FaqBlock::getId())->toBe('qalam-faq');

    foreach ([...Plugin::BLOCKS, \QalamSections\DisplayRules\Blocks\RuleBlock::class] as $block) {
        expect(BlockCategory::of($block))->not->toBe(BlockCategory::OTHER);

        foreach (['ar', 'en'] as $locale) {
            app()->setLocale($locale);
            expect($block::getLabel())->not->toStartWith('Section: ')->not->toStartWith('قسم: ')->not->toContain('::');
        }
    }
});

it('shows the grouped, searchable picker and the move and duplicate tools in the saved section editor', function () {
    $this->actingAs(User::factory()->role('admin')->create());

    $html = $this->get(PatternResource::getUrl('create'))->assertOk()
        ->assertSee(__('filament-forms::components.rich_editor.tools.custom_blocks'))
        ->assertDontSee('العناصر المخصصة')
        ->assertSee('fi-fo-rich-editor-custom-blocks-search', false)
        ->assertSee('fi-fo-rich-editor-custom-blocks-grid', false)
        ->assertSee(BlockCategory::label(BlockCategory::LAYOUT))
        ->assertSee(BlockCategory::label(BlockCategory::MARKETING))
        ->getContent();

    foreach (BlockPicker::TOOLS as $tool) {
        expect($html)->toContain('data-rich-editor-tool="'.$tool.'"');
    }

    expect($html)->toContain('floatingToolbar::customBlock')
        ->toContain(e(__('blocks.tools.move_up')))
        ->toContain(e(__('blocks.tools.duplicate')));
});

it('lists sections in groups with a search box in the visual editor and still checks the chosen type', function () {
    $this->actingAs(User::factory()->role('editor')->create());
    $pattern = Pattern::query()->create(['name' => 'شريط محفوظ', 'content' => polishDoc(polishBlock('hero', ['heading' => 'محفوظ']))]);
    $page = polishPage(polishDoc(polishBlock('hero', ['heading' => 'أ'])));

    $picker = Blocks::picker();
    $ids = array_merge(...array_map(fn (array $group) => array_column($group['blocks'], 'id'), $picker));

    expect(array_column($picker, 'label'))->toContain(BlockCategory::label(BlockCategory::MARKETING))
        ->and(end($picker)['label'])->toBe(__('qalam-sections::patterns.title'))
        ->and($ids)->toContain('qalam-section-hero')->toContain('saved:'.$pattern->id)->not->toContain(SavedSectionBlock::getId())
        ->and(array_diff(array_keys(Blocks::addable()), $ids))->toBe([]);

    $component = Livewire::test(VisualEditor::class, ['record' => $page->id])
        ->assertSee(__('qalam-sections::visual.search'))
        ->assertSeeHtml('id="qv-search"')
        ->assertSee(BlockCategory::label(BlockCategory::SOCIAL_PROOF))
        ->assertSeeHtml("wire:click=\"pick('qalam-section-pricing')\"")
        ->assertSeeHtml("wire:click=\"pick('saved:".$pattern->id."')\"")
        ->assertDontSeeHtml('id="qv-new-block"')
        ->set('newPosition', 'start')
        ->call('pick', 'qalam-section-pricing')
        ->assertSet('editingBlock', 'qalam-section-pricing')
        ->assertSet('insertAt', 0);

    $component->call('closeBlock')->call('pick', 'qalam-section-nope"><script>')->assertSet('editingBlock', null)->assertSet('insertAt', null);
    $component->call('pick', 'saved:'.$pattern->id);

    expect(Document::from($component->get('document'))->blockId(0))->toBe(SavedSectionBlock::getId());
});

it('names each list button by its item and says what a move, copy or delete did', function () {
    $this->actingAs(User::factory()->role('editor')->create());
    $page = polishPage(polishDoc(polishBlock('hero', ['heading' => 'أ']), polishBlock('hero', ['heading' => 'ب']), polishBlock('hero', ['heading' => 'ج'])));
    $t = fn (string $key, array $replace = []) => __('qalam-sections::visual.'.$key, $replace);

    $component = Livewire::test(VisualEditor::class, ['record' => $page->id])
        ->assertSee($t('move_down', ['position' => 1]))
        ->assertSee($t('duplicate', ['position' => 2]))
        ->assertSee($t('hide', ['position' => 3]))
        ->assertSee($t('delete', ['position' => 3]))
        ->assertSeeHtml('data-qv-action="up"')
        ->assertSeeHtml('aria-live="polite"')
        ->call('moveDown', 0)
        ->assertSet('announcement', $t('announce.moved', ['position' => 2, 'count' => 3]))
        ->assertSee($t('announce.moved', ['position' => 2, 'count' => 3]))
        ->call('duplicateNode', 2)
        ->assertSet('announcement', $t('announce.duplicated', ['position' => 4, 'count' => 4]))
        ->call('toggleNode', 0)
        ->assertSet('announcement', $t('announce.now_hidden', ['position' => 1, 'count' => 4]))
        ->call('removeNode', 3)
        ->assertSet('announcement', $t('announce.removed', ['position' => 4, 'count' => 3]));

    $before = $component->get('announcement');
    $component->call('moveUp', 0)->assertSet('announcement', $before);
});

it('draws comparison cells from the chosen kind', function () {
    $columns = [['title' => 'أساسي'], ['title' => 'احترافي'], ['title' => 'مؤسسات']];
    $new = polishComparison(['columns' => $columns, 'rows' => [
        ['label' => 'الدعم', 'c1_type' => 'no', 'c2_type' => 'yes', 'c3_type' => 'text', 'c3' => 'yes'],
        ['label' => 'المستخدمون', 'c1_type' => 'text', 'c1' => '', 'c2_type' => 'empty', 'c2' => 'يُتجاهل', 'c3_type' => 'yes', 'c3' => 'نص قديم'],
    ]]);

    expect(substr_count($new, 'class="qs-cmp-yes"'))->toBe(2)
        ->and(substr_count($new, 'class="qs-cmp-no"'))->toBe(1)
        ->and($new)->toContain('>yes</td>')->not->toContain('يُتجاهل')->not->toContain('نص قديم')
        ->and(substr_count($new, '<span aria-hidden="true">—</span>'))->toBe(2);

    expect(ComparisonBlock::cell('YES'))->toBe(['type' => 'text', 'text' => 'YES'])
        ->and(ComparisonBlock::cell('YES', 'text'))->toBe(['type' => 'text', 'text' => 'YES'])
        ->and(ComparisonBlock::cell('x', 'bogus'))->toBe(['type' => 'text', 'text' => 'x'])
        ->and(ComparisonBlock::columnTitles([['title' => 'أ'], ['title' => ''], ['title' => 'ج']]))->toBe([1 => 'أ', 2 => __('qalam-sections::messages.comparison_column').' 2', 3 => 'ج'])
        ->and(count(ComparisonBlock::columnTitles(array_fill(0, 9, ['title' => 'x']))))->toBe(ComparisonBlock::MAX_COLUMNS);
});

function polishComparison(array $config): string
{
    return ComparisonBlock::toHtml($config, []);
}

it('saves only the cells of the comparison columns and checks each cell kind', function () {
    $this->actingAs(User::factory()->role('editor')->create());
    $page = polishPage(polishDoc(polishBlock('comparison', [
        'heading' => 'قارن',
        'columns' => [['title' => 'أساسي'], ['title' => 'احترافي'], ['title' => 'مؤسسات']],
        'rows' => [['label' => 'الدعم', 'c1_type' => 'no', 'c2_type' => 'yes', 'c3_type' => 'text', 'c3' => 'على مدار الساعة', 'c4_type' => 'text', 'c4' => 'خارج الأعمدة']],
    ])));

    $component = Livewire::test(VisualEditor::class, ['record' => $page->id])->call('selectNode', 0)->assertSet('editingBlock', 'qalam-section-comparison');
    $row = array_values($component->get('blockData.rows'))[0];

    expect($row['c1_type'])->toBe('no')
        ->and($row['c2_type'])->toBe('yes')
        ->and($row['c3_type'])->toBe('text')
        ->and($row['c3'])->toBe('على مدار الساعة');

    $key = array_key_first($component->get('blockData.rows'));
    $component->set('blockData.rows.'.$key.'.c2_type', 'text')->set('blockData.rows.'.$key.'.c2', 'حتى 5')->call('applyBlock')->assertHasNoErrors();

    $saved = Document::from($component->get('document'))->config(0);
    $savedRow = array_values($saved['rows'])[0];

    expect($savedRow)->toMatchArray(['label' => 'الدعم', 'c1_type' => 'no', 'c2_type' => 'text', 'c2' => 'حتى 5', 'c3_type' => 'text', 'c3' => 'على مدار الساعة'])
        ->and($savedRow)->not->toHaveKey('c4')->not->toHaveKey('c4_type')->not->toHaveKey('c1')
        ->and(array_column(array_values($saved['columns']), 'title'))->toBe(['أساسي', 'احترافي', 'مؤسسات']);

    $html = ComparisonBlock::toHtml($saved, []);
    expect($html)->toContain('حتى 5')->toContain('على مدار الساعة')->and(substr_count($html, 'class="qs-cmp-no"'))->toBe(1);

    $component->set('blockData.rows.'.$key.'.c1_type', 'nonsense')->call('applyBlock')->assertHasErrors(['blockData.rows.'.$key.'.c1_type']);
});

it('edits price lists, timelines, pricing and accordions through their tidied forms', function () {
    $this->actingAs(User::factory()->role('editor')->create());
    $page = polishPage(polishDoc(
        polishBlock('price-list', ['heading' => 'قائمة', 'groups' => [['title' => 'مشروبات', 'items' => [['name' => 'قهوة', 'price' => '12', 'description' => 'عربية'], ['name' => 'شاي', 'price' => '8']]]]]),
        polishBlock('timeline', ['items' => [['date' => '2020', 'title' => 'البداية', 'text' => 'انطلقنا'], ['date' => '2024', 'title' => 'التوسع']]]),
        polishBlock('pricing', ['plans' => [['name' => 'أساسي', 'price' => '99', 'features' => "ميزة\nأخرى"]]]),
        polishBlock('accordion', ['items' => [['title' => 'س1', 'body' => 'ج1'], ['title' => 'س2', 'body' => 'ج2']]]),
    ));

    $component = Livewire::test(VisualEditor::class, ['record' => $page->id]);

    foreach ([0, 1, 2, 3] as $index) {
        $before = Document::from($component->get('document'))->config($index);
        $component->call('selectNode', $index)
            ->assertSee(__('qalam-sections::messages.placement'))
            ->assertSee(__('qalam-sections::style.title'))
            ->call('applyBlock')
            ->assertHasNoErrors();
        $after = Document::from($component->get('document'))->config($index);

        foreach (['groups', 'items', 'plans'] as $list) {
            if (isset($before[$list])) {
                expect(array_values($after[$list]))->toHaveCount(count($before[$list]));
            }
        }
    }

    $doc = Document::from($component->get('document'));

    expect(array_values(array_values($doc->config(0)['groups'])[0]['items'])[1])->toMatchArray(['name' => 'شاي', 'price' => '8'])
        ->and(array_values($doc->config(1)['items'])[0])->toMatchArray(['date' => '2020', 'title' => 'البداية', 'text' => 'انطلقنا'])
        ->and(array_values($doc->config(2)['plans'])[0])->toMatchArray(['name' => 'أساسي', 'price' => '99'])
        ->and(array_values($doc->config(3)['items'])[1])->toMatchArray(['title' => 'س2', 'body' => 'ج2']);

    $key = array_key_first($component->call('selectNode', 1)->get('blockData.items'));
    $component->set('blockData.items.'.$key.'.title', '')->call('applyBlock')->assertHasErrors(['blockData.items.'.$key.'.title']);
});

it('stores a page as a structured document of typed blocks and escapes hostile settings when rendering', function () {
    $this->actingAs(User::factory()->role('editor')->create());
    $x = '<script>alert(1)</script><img src=x onerror=alert(2)>';
    $j = 'javascript:alert(3)';
    $page = polishPage(polishDoc(polishBlock('hero', ['heading' => 'أ'])));

    $component = Livewire::test(VisualEditor::class, ['record' => $page->id])
        ->call('pick', 'qalam-section-comparison')
        ->set('blockData.heading', $x)
        ->set('blockData.feature_label', $x)
        ->set('blockData.anchor', 'x" onmouseover="alert(4)');

    $columns = array_keys($component->get('blockData.columns') ?? []);

    while (count($columns) < 2) {
        $component->set('blockData.columns.c'.count($columns), ['title' => $x]);
        $columns = array_keys($component->get('blockData.columns'));
    }

    foreach ($columns as $column) {
        $component->set('blockData.columns.'.$column.'.title', $x);
    }

    $component->set('blockData.rows', ['r1' => ['label' => $x, 'c1_type' => 'text', 'c1' => $x, 'c2_type' => 'text', 'c2' => $x]])
        ->call('applyBlock')
        ->assertHasNoErrors()
        ->call('save');

    $raw = json_decode((string) DB::table('posts')->where('id', $page->id)->value('content'), true);

    expect($raw['type'])->toBe('doc')->and($raw['content'])->toHaveCount(2);

    foreach ($raw['content'] as $node) {
        expect($node)->toHaveKeys(['type', 'attrs'])
            ->and($node['type'])->toBe('customBlock')
            ->and($node['attrs']['id'])->toStartWith('qalam-section-')
            ->and($node['attrs']['config'])->toBeArray()
            ->and(array_keys($node['attrs']))->toEqualCanonicalizing(['id', 'config']);
    }

    expect($raw['content'][1]['attrs']['config']['heading'])->toBe($x);

    $stored = (string) DB::table('posts')->where('id', $page->id)->value('content_html');
    $served = $this->get('/'.$page->slug)->assertOk()->getContent();
    $hostile = [
        polishBlock('price-list', ['heading' => $x, 'groups' => [['title' => $x, 'items' => [['name' => $x, 'price' => $x, 'description' => $x]]]]]),
        polishBlock('timeline', ['heading' => $x, 'items' => [['date' => $x, 'title' => $x, 'text' => $x], ['date' => $x, 'title' => $x]]]),
        polishBlock('pricing', ['heading' => $x, 'plans' => [['name' => $x, 'price' => $x, 'period' => $x, 'features' => $x, 'button_label' => $x, 'button_url' => $j, 'featured' => true]]]),
        polishBlock('accordion', ['heading' => $x, 'items' => [['title' => $x, 'body' => $x], ['title' => $x, 'body' => $x]]]),
        polishBlock('comparison', ['columns' => [['title' => $x], ['title' => $x]], 'highlight' => '1" onclick="x', 'rows' => [['label' => $x, 'c1_type' => 'yes"><script>', 'c1' => $x, 'c2_type' => 'text', 'c2' => $x]], 'css_class' => 'a" onclick="x', 'background' => 'red" onclick="x']),
    ];
    $other = polishPage(polishDoc(...$hostile));
    $rendered = (string) DB::table('posts')->where('id', $other->id)->value('content_html').$this->get('/'.$other->slug)->assertOk()->getContent();

    foreach ([$stored, $served, $rendered] as $html) {
        expect($html)->not->toContain('<script>alert(1)')
            ->not->toContain('<img src=x')
            ->not->toMatch('/(href|src|action)\s*=\s*["\']?\s*javascript:/i')
            ->toContain('&lt;script&gt;alert(1)&lt;/script&gt;');

        expect(preg_replace('/"[^"]*"/', '""', $html))->not->toMatch('/<[^>]*\son(error|click|mouseover)\s*=/i');
    }

    expect($stored)->not->toContain('id="x&quot;')->toContain('qs-cmp');
});

it('tells a blank page from one with content', function () {
    expect(Document::isBlank(null))->toBeTrue()
        ->and(Document::isBlank([]))->toBeTrue()
        ->and(Document::isBlank('  '))->toBeTrue()
        ->and(Document::isBlank(['type' => 'doc', 'content' => []]))->toBeTrue()
        ->and(Document::isBlank(['type' => 'doc', 'content' => [['type' => 'paragraph']]]))->toBeTrue()
        ->and(Document::isBlank(['type' => 'doc', 'content' => [['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => '  ']]], ['type' => 'heading', 'attrs' => ['level' => 2]]]]))->toBeTrue()
        ->and(Document::isBlank(['type' => 'doc', 'content' => [['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => 'مرحبا']]]]]))->toBeFalse()
        ->and(Document::isBlank(['type' => 'doc', 'content' => [['type' => 'paragraph', 'content' => [['type' => 'image', 'attrs' => ['src' => '/a.png']]]]]]))->toBeFalse()
        ->and(Document::isBlank(polishDoc(polishBlock('spacer', []))))->toBeFalse()
        ->and(Document::isBlank(['type' => 'doc', 'content' => [['type' => 'horizontalRule']]]))->toBeFalse()
        ->and(Document::isBlank('<p>نص</p>'))->toBeFalse()
        ->and(Document::isBlank(5))->toBeFalse();
});

it('asks before a template replaces existing content and keeps the content when the answer is no', function () {
    $this->actingAs(User::factory()->role('admin')->create());
    $mine = polishDoc(['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => 'كتبت هذا بنفسي']]]);
    $template = Pattern::query()->create(['name' => 'قالبي', 'content' => polishDoc(polishBlock('cta', ['heading' => 'من القالب'])), 'is_template' => true]);

    $form = Livewire::test(CreatePage::class)
        ->fillForm(['title' => 'صفحتي', 'content' => $mine])
        ->fillForm(['qalam_sections_template' => 'builtin:contact'])
        ->assertActionMounted(polishConfirm())
        ->assertMountedActionModalSee(__('qalam-sections::site.replace_content'))
        ->assertMountedActionModalSee(__('qalam-sections::site.replace_content_help'))
        ->assertSchemaStateSet(['content' => $mine, 'qalam_sections_template' => null], 'form');

    $form->unmountAction()
        ->assertActionNotMounted(polishConfirm())
        ->assertSchemaStateSet(['content' => $mine, 'qalam_sections_template' => null]);

    $form->fillForm(['qalam_sections_template' => $template->id])
        ->assertActionMounted(polishConfirm())
        ->assertSchemaStateSet(['content' => $mine], 'form')
        ->callMountedAction()
        ->assertHasNoActionErrors()
        ->assertSchemaStateSet(['content' => $template->content, 'qalam_sections_template' => $template->id]);

    $form->fillForm(['qalam_sections_template' => 'builtin:nope'])
        ->assertActionNotMounted(polishConfirm())
        ->assertSchemaStateSet(['content' => $template->content]);

    $form->fillForm(['qalam_sections_template' => null, 'status' => Post::DRAFT, 'locale' => 'ar'])->call('create')->assertHasNoFormErrors();

    expect(Post::query()->where('title', 'صفحتي')->firstOrFail()->content)->toBe($template->content);
});

it('applies a template straight away on a blank page', function () {
    $this->actingAs(User::factory()->role('admin')->create());

    Livewire::test(CreatePage::class)
        ->fillForm(['content' => polishDoc(['type' => 'paragraph'])])
        ->fillForm(['qalam_sections_template' => 'builtin:faq'])
        ->assertActionNotMounted(polishConfirm())
        ->assertSchemaStateSet(['content' => Library::content('faq', 'ar')]);
});

it('gathers the FAQ, saved sections and page templates under one Content library entry', function () {
    $hubs = Hooks::applyFilters('admin.hubs', []);

    expect($hubs)->toHaveKey(Plugin::LIBRARY)
        ->and($hubs[Plugin::LIBRARY]['label'])->toBe(__('qalam-sections::library.title'))
        ->and($hubs[Plugin::LIBRARY]['group'])->toBe(__('admin.nav.content'))
        ->and(array_column($hubs[Plugin::LIBRARY]['items'], 'page'))->toBe([FaqResource::class, PatternResource::class, Gallery::class])
        ->and(app(PluginManager::class)->instance('qalam-sections')->adminResources())->toBe([FaqResource::class, PatternResource::class]);

    $this->actingAs(User::factory()->role('admin')->create());

    foreach ([FaqResource::getUrl(), PatternResource::getUrl(), Gallery::getUrl()] as $url) {
        $response = $this->get($url)->assertOk()->assertSee(__('qalam-sections::library.title'));

        foreach ([__('qalam-sections::faq.title'), __('qalam-sections::patterns.title'), __('qalam-sections::templates.title')] as $tab) {
            $response->assertSee($tab);
        }
    }

    expect(FaqResource::getUrl())->toEndWith('/qalam-faq')
        ->and(PatternResource::getUrl())->toEndWith('/qalam-saved-sections')
        ->and(Gallery::getUrl())->toEndWith('/qalam-sections/templates');

    $this->actingAs(User::factory()->role('author')->create());

    expect(FaqResource::canAccess())->toBeFalse()->and(PatternResource::canAccess())->toBeFalse()->and(Gallery::canAccess())->toBeFalse();
});

it('moves the cells of later columns back and follows the highlight when a comparison column is removed', function () {
    $rows = ['a' => ['label' => 'الدعم', 'c1_type' => 'no', 'c2_type' => 'text', 'c2' => 'حتى 5', 'c3_type' => 'yes', 'c4' => 'قديم'], 'b' => ['label' => 'السعر', 'c1' => '10', 'c2' => '20', 'c3' => '30']];

    [$without, $highlight] = ComparisonBlock::withoutColumn($rows, 2, '3');

    expect($without['a'])->toBe(['label' => 'الدعم', 'c1_type' => 'no', 'c2_type' => 'yes', 'c3' => 'قديم'])
        ->and($without['b'])->toBe(['label' => 'السعر', 'c1' => '10', 'c2' => '30'])
        ->and($highlight)->toBe('2')
        ->and(ComparisonBlock::withoutColumn($rows, 2, '2')[1])->toBeNull()
        ->and(ComparisonBlock::withoutColumn($rows, 2, '1')[1])->toBe('1')
        ->and(ComparisonBlock::withoutColumn($rows, 5, null))->toBe([$rows, null]);

    $this->actingAs(User::factory()->role('editor')->create());
    $page = polishPage(polishDoc(polishBlock('comparison', [
        'columns' => [['title' => 'أساسي'], ['title' => 'احترافي'], ['title' => 'مؤسسات']],
        'highlight' => '3',
        'rows' => [['label' => 'الدعم', 'c1_type' => 'no', 'c2_type' => 'text', 'c2' => 'حتى 5', 'c3_type' => 'text', 'c3' => 'على مدار الساعة']],
    ])));

    $component = Livewire::test(VisualEditor::class, ['record' => $page->id])->call('selectNode', 0);
    $columns = array_keys($component->get('blockData.columns'));

    $component->assertActionHidden(TestAction::make('moveUp')->schemaComponent('columns', 'blockForm')->arguments(['item' => $columns[1]]))
        ->assertActionHidden(TestAction::make('clone')->schemaComponent('columns', 'blockForm')->arguments(['item' => $columns[1]]))
        ->callAction(TestAction::make('delete')->schemaComponent('columns', 'blockForm')->arguments(['item' => $columns[1]]))
        ->call('applyBlock')
        ->assertHasNoErrors();

    $saved = Document::from($component->get('document'))->config(0);
    $row = array_values($saved['rows'])[0];

    expect(array_column(array_values($saved['columns']), 'title'))->toBe(['أساسي', 'مؤسسات'])
        ->and($row)->toMatchArray(['label' => 'الدعم', 'c1_type' => 'no', 'c2_type' => 'text', 'c2' => 'على مدار الساعة'])
        ->and($row)->not->toHaveKey('c3')->not->toHaveKey('c3_type')
        ->and((string) $saved['highlight'])->toBe('2');

    $html = polishComparison($saved);

    expect($html)->toContain('على مدار الساعة')->not->toContain('حتى 5')->not->toContain('احترافي');
});

it('redraws the row cells when the number of columns changes', function () {
    $this->actingAs(User::factory()->role('editor')->create());
    $page = polishPage(polishDoc(polishBlock('comparison', [
        'columns' => [['title' => 'أساسي'], ['title' => 'احترافي']],
        'rows' => [['label' => 'المستخدمون', 'c1_type' => 'text', 'c1' => 'حتى 3', 'c2_type' => 'text', 'c2' => 'بلا حد']],
    ])));

    $component = Livewire::test(VisualEditor::class, ['record' => $page->id])->call('selectNode', 0);
    $key = array_key_first($component->get('blockData.rows'));
    $row = $component->get('blockData.rows.'.$key);

    expect($row['c1_type'])->toBe('text')
        ->and($row['c1'])->toBe('حتى 3')
        ->and($row['c2_type'])->toBe('text')
        ->and($row['c2'])->toBe('بلا حد');

    $component->assertSeeHtml('blockData.rows.'.$key.'.c2_type')
        ->assertDontSeeHtml('blockData.rows.'.$key.'.c3_type')
        ->callAction(TestAction::make('add')->schemaComponent('columns', 'blockForm'))
        ->assertSeeHtml('blockData.rows.'.$key.'.c3_type')
        ->assertDontSeeHtml('blockData.rows.'.$key.'.c4_type');

    $added = array_key_last($component->get('blockData.columns'));

    $component->set('blockData.columns.'.$added.'.title', 'مؤسسات')
        ->set('blockData.rows.'.$key.'.c3_type', 'yes')
        ->call('applyBlock')
        ->assertHasNoErrors();

    $saved = Document::from($component->get('document'))->config(0);

    expect(array_values($saved['rows'])[0])->toMatchArray(['c1_type' => 'text', 'c1' => 'حتى 3', 'c2_type' => 'text', 'c2' => 'بلا حد', 'c3_type' => 'yes'])
        ->and(array_column(array_values($saved['columns']), 'title'))->toBe(['أساسي', 'احترافي', 'مؤسسات']);
});

it('leaves testimonials out of the Content library while that plugin is active but did not start', function () {
    $plugins = app(PluginManager::class);
    expect($plugins->activate('qalam-testimonials'))->toBe([])->and($plugins->isBooted('qalam-testimonials'))->toBeTrue();

    $pages = fn () => array_column(Hooks::applyFilters('admin.hubs', [])[Plugin::LIBRARY]['items'], 'page');

    expect($pages())->toHaveCount(5);

    $booted = new ReflectionProperty(PluginManager::class, 'booted');
    $booted->setValue($plugins, array_diff_key($booted->getValue($plugins), ['qalam-testimonials' => true]));

    expect($plugins->isActive('qalam-testimonials'))->toBeTrue()
        ->and($plugins->isBooted('qalam-testimonials'))->toBeFalse()
        ->and($pages())->toBe([FaqResource::class, PatternResource::class, Gallery::class]);

    $this->actingAs(User::factory()->role('admin')->create());
    $this->get(FaqResource::getUrl())->assertOk()->assertSee(__('qalam-sections::library.title'));
});
