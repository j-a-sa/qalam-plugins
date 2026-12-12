<?php

use App\Models\Post;
use App\Models\User;
use App\Plugins\PluginManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use QalamSections\Blocks\SavedSectionBlock;
use QalamSections\Patterns\Pattern;
use QalamSections\Patterns\Patterns;
use QalamSections\Patterns\Resources\PatternResource;
use QalamSections\Patterns\Resources\Pages\CreatePattern;
use Tests\TestCase;

pest()->extend(TestCase::class)->use(RefreshDatabase::class);

beforeEach(function () {
    expect(app(PluginManager::class)->activate('qalam-sections'))->toBe([]);
});

function savedDoc(array ...$nodes): array
{
    return ['type' => 'doc', 'content' => $nodes];
}

function savedHero(string $heading): array
{
    return ['type' => 'customBlock', 'attrs' => ['id' => 'qalam-section-hero', 'config' => ['heading' => $heading, 'layout' => 'center']]];
}

function savedEmbed(int $id): array
{
    return ['type' => 'customBlock', 'attrs' => ['id' => 'qalam-section-saved', 'config' => ['pattern' => $id]]];
}

function savedPage(array $content): Post
{
    return Post::factory()->page()->published()->create(['slug' => 'saved-'.uniqid(), 'locale' => 'ar', 'content' => $content]);
}

it('registers the saved section block', function () {
    $ids = collect(app(PluginManager::class)->editorBlocks())->map(fn ($b) => $b::getId());

    expect($ids)->toContain(SavedSectionBlock::getId());
});

it('renders the current content of a saved section, so edits reach every page', function () {
    $pattern = Pattern::query()->create(['name' => 'Banner', 'content' => savedDoc(savedHero('العرض الأول'))]);
    $first = savedPage(savedDoc(savedEmbed($pattern->id)));
    $second = savedPage(savedDoc(['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => 'مقدمة']]], savedEmbed($pattern->id)));

    expect($first->content_html)->toContain('data-qalam-pattern="'.$pattern->id.'"')->not->toContain('العرض الأول');

    $html = $this->get('/'.$first->slug)->assertOk()->getContent();
    expect($html)->toContain('العرض الأول')
        ->not->toContain('data-qalam-pattern')
        ->and(substr_count($html, 'id="qalam-sections-css"'))->toBe(1);

    $pattern->update(['content' => savedDoc(savedHero('العرض الجديد'))]);

    foreach ([$first, $second] as $post) {
        $this->get('/'.$post->slug)->assertOk()->assertSee('العرض الجديد')->assertDontSee('العرض الأول');
    }
});

it('renders nothing once the saved section is deleted', function () {
    $pattern = Pattern::query()->create(['name' => 'Banner', 'content' => savedDoc(savedHero('سيحذف'))]);
    $post = savedPage(savedDoc(savedEmbed($pattern->id)));
    $pattern->delete();

    $this->get('/'.$post->slug)->assertOk()->assertDontSee('سيحذف')->assertDontSee('data-qalam-pattern', false);
    expect(SavedSectionBlock::toPreviewHtml(['pattern' => $pattern->id]))->toContain(__('qalam-sections::patterns.missing'));
});

it('skips a saved section that embeds itself or forms a cycle', function () {
    $a = Pattern::query()->create(['name' => 'A', 'content' => savedDoc()]);
    $b = Pattern::query()->create(['name' => 'B', 'content' => savedDoc()]);
    $a->update(['content' => savedDoc(savedHero('قسم أ'), savedEmbed($a->id), savedEmbed($b->id))]);
    $b->update(['content' => savedDoc(savedHero('قسم ب'), savedEmbed($a->id))]);

    $html = Patterns::expand(Patterns::placeholder($a->id));

    expect(substr_count($html, 'قسم أ'))->toBe(1)
        ->and(substr_count($html, 'قسم ب'))->toBe(1)
        ->and($html)->not->toContain('data-qalam-pattern')
        ->and(SavedSectionBlock::toPreviewHtml(['pattern' => $a->id]))->toContain('قسم أ')->toContain('<strong>A</strong>');
});

it('stops nesting saved sections past the depth limit', function () {
    $ids = [];

    foreach (range(1, Patterns::MAX_DEPTH + 2) as $level) {
        $ids[$level] = Pattern::query()->create(['name' => 'L'.$level, 'content' => savedDoc(savedHero('مستوى '.$level))])->id;
    }

    foreach (range(1, Patterns::MAX_DEPTH + 1) as $level) {
        Pattern::query()->whereKey($ids[$level])->first()->update(['content' => savedDoc(savedHero('مستوى '.$level), savedEmbed($ids[$level + 1]))]);
    }

    $html = Patterns::expand(Patterns::placeholder($ids[1]));

    expect($html)->toContain('مستوى '.Patterns::MAX_DEPTH)
        ->not->toContain('مستوى '.(Patterns::MAX_DEPTH + 1))
        ->not->toContain('data-qalam-pattern');
});

it('ignores placeholders without a valid id', function () {
    expect(Patterns::expand('<p>x</p>'.Patterns::placeholder('abc')))->toBe('<p>x</p>')
        ->and(SavedSectionBlock::toHtml(['pattern' => '5"><b'], []))->toBe('<div class="qalam-pattern-embed" data-qalam-pattern="5"></div>');
});

it('lets editors manage saved sections in the admin', function () {
    $this->actingAs(User::factory()->role('admin')->create());
    Pattern::query()->create(['name' => 'Footer banner', 'content' => savedDoc(savedHero('x'))]);

    $this->get(PatternResource::getUrl('index'))->assertOk()->assertSee('Footer banner');

    Livewire::test(CreatePattern::class)
        ->fillForm(['name' => 'Promo', 'content' => savedDoc(savedHero('ترويج'))])
        ->call('create')
        ->assertHasNoFormErrors();

    expect(Pattern::query()->where('name', 'Promo')->first()?->content)->toBeArray();
});

it('keeps a block image uploaded on a new saved section when the block is reopened, even if the session was lost', function () {
    Illuminate\Support\Facades\Storage::fake('uploads');
    $this->actingAs(User::factory()->role('admin')->create());
    $this->startSession();
    $action = fn (array $config, string $mode) => Filament\Actions\Testing\TestAction::make('customBlock')->schemaComponent('content')
        ->arguments(['id' => 'qalam-section-logos', 'config' => $config, 'mode' => $mode, 'editorSelection' => $mode === 'edit' ? ['type' => 'node', 'anchor' => 0] : ['type' => 'text', 'anchor' => 1, 'head' => 1]]);

    $page = Livewire::test(CreatePattern::class)
        ->callAction($action([], 'insert'), ['logos' => [Illuminate\Http\UploadedFile::fake()->image('a.png')]])
        ->assertHasNoErrors();
    $saved = Illuminate\Support\Facades\Storage::disk('uploads')->allFiles('sections');
    expect($saved)->toHaveCount(1);
    session()->flush();

    $page->callAction($action(['logos' => $saved], 'edit'), ['logos' => [...$saved, Illuminate\Http\UploadedFile::fake()->image('b.png')]])
        ->assertHasNoErrors();

    expect(Illuminate\Support\Facades\Storage::disk('uploads')->allFiles('sections'))->toHaveCount(2);
});

it('refuses a block image path another user uploaded on a new saved section', function () {
    Illuminate\Support\Facades\Storage::fake('uploads');
    Illuminate\Support\Facades\Storage::disk('uploads')->put('sections/2026/12/theirs.png', 'x');
    $this->actingAs(User::factory()->role('admin')->create());

    Livewire::test(CreatePattern::class)
        ->callAction(Filament\Actions\Testing\TestAction::make('customBlock')->schemaComponent('content')
            ->arguments(['id' => 'qalam-section-logos', 'config' => [], 'mode' => 'insert', 'editorSelection' => ['type' => 'text', 'anchor' => 0, 'head' => 0]]), ['logos' => ['sections/2026/12/theirs.png']])
        ->assertHasErrors();
});
