<?php

use App\Core\Security\AntiBot;
use App\Models\User;
use App\Plugins\Hooks;
use App\Plugins\PluginManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use QalamKnowledgeBase\Filament\Resources\Articles\ArticleResource;
use QalamKnowledgeBase\Filament\Resources\Articles\Pages\CreateArticle;
use QalamKnowledgeBase\KnowledgeBase;
use QalamKnowledgeBase\Models\Article;
use QalamKnowledgeBase\Models\Category;
use QalamKnowledgeBase\Models\Feedback;
use Tests\TestCase;

pest()->extend(TestCase::class)->use(RefreshDatabase::class);

function qkbDoc(string $text): array
{
    return ['type' => 'doc', 'content' => [['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => $text]]]]];
}

beforeEach(function () {
    expect(app(PluginManager::class)->activate('qalam-knowledge-base'))->toBe([]);
    $this->billing = Category::query()->create(['name' => 'الفواتير والدفع', 'description' => 'كل ما يخص الدفع']);
    $this->refund = Article::query()->create(['category_id' => $this->billing->id, 'title' => 'كيف أسترجع مبلغ الطلب؟', 'summary' => 'خطوات طلب الاسترجاع', 'body' => qkbDoc('يمكنك طلب استرجاع المبلغ خلال أربعة عشر يوماً من الاستلام.')]);
    $this->invoice = Article::query()->create(['category_id' => $this->billing->id, 'title' => 'أين أجد فاتورتي الضريبية؟', 'body' => qkbDoc('تصلك الفاتورة بالبريد بعد الدفع.'), 'views' => 40]);
});

it('creates articles with Arabic addresses and keeps them unique', function () {
    $this->actingAs(User::factory()->role('editor')->create());

    Livewire::test(CreateArticle::class)
        ->fillForm(['title' => 'كيف أسترجع مبلغ الطلب؟', 'category_id' => $this->billing->id, 'is_published' => true, 'body' => qkbDoc('نص المقالة')])
        ->call('create')->assertHasNoFormErrors();

    expect($this->refund->slug)->toBe('كيف-أسترجع-مبلغ-الطلب')
        ->and(Article::query()->latest('id')->value('slug'))->toBe('كيف-أسترجع-مبلغ-الطلب-2')
        ->and(Article::query()->create(['title' => 'Search', 'body' => qkbDoc('x')])->slug)->toBe('search-1')
        ->and($this->refund->search_text)->toContain('اربعه عشر');

    foreach ([ArticleResource::getUrl('index'), ArticleResource::getUrl('create'), ArticleResource::getUrl('edit', ['record' => $this->refund]), '/admin/qalam-knowledge-base-categories'] as $url) {
        $this->get($url)->assertOk();
    }

    $this->actingAs(User::factory()->role('author')->create());
    expect($this->get(ArticleResource::getUrl('index'))->status())->toBeIn([302, 403]);
});

it('serves the help center, categories and articles to visitors', function () {
    $draft = Article::query()->create(['category_id' => $this->billing->id, 'title' => 'مسودة سرية', 'body' => qkbDoc('x'), 'is_published' => false]);
    $later = Article::query()->create(['title' => 'مقالة مجدولة', 'body' => qkbDoc('x'), 'published_at' => now()->addDay()]);

    $this->get('/help')->assertOk()->assertSee('مركز المساعدة')->assertSee('الفواتير والدفع')->assertSee('مقالتان')->assertSee('أين أجد فاتورتي الضريبية؟')->assertDontSee('مسودة سرية');
    $this->get('/help/c/'.rawurlencode($this->billing->slug))->assertOk()->assertSee('كيف أسترجع مبلغ الطلب؟')->assertSee('خطوات طلب الاسترجاع');
    $this->get('/help/'.rawurlencode($this->refund->slug))->assertOk()->assertSee('أربعة عشر يوماً')->assertSee('هل أفادتك هذه المقالة؟')->assertSee('أين أجد فاتورتي الضريبية؟');
    expect($this->refund->fresh()->views)->toBe(1);

    $this->get('/help/'.rawurlencode($draft->slug))->assertNotFound();
    $this->get('/help/'.rawurlencode($later->slug))->assertNotFound();
    $this->get('/help/c/nothing-here')->assertNotFound();

    $urls = collect(Hooks::applyFilters('sitemap.urls', []))->pluck('loc');
    expect($urls)->toContain(url('/help'))->toContain(url('/help/'.rawurlencode($this->refund->slug)))->not->toContain(url('/help/'.rawurlencode($draft->slug)));
});

it('finds articles whatever the Arabic spelling', function () {
    expect(KnowledgeBase::search('استرجاع المبلغ', 'ar')->pluck('id')->all())->toBe([$this->refund->id])
        ->and(KnowledgeBase::search('الفاتوره', 'ar')->pluck('id')->all())->toBe([$this->invoice->id])
        ->and(KnowledgeBase::search('الفاتورة', 'ar')->pluck('id')->all())->toBe([$this->invoice->id])
        ->and(KnowledgeBase::search('a', 'ar'))->toBeEmpty()
        ->and(KnowledgeBase::search('% _', 'ar'))->toBeEmpty();

    $this->get('/help/search?q='.urlencode('استرجاع'))->assertOk()->assertSee('كيف أسترجع مبلغ الطلب؟')->assertHeader('X-Robots-Tag', 'noindex');
    $this->get('/help/search?q='.urlencode('لا يوجد شيء كهذا'))->assertOk()->assertSee('لم نجد مقالات');

    $this->getJson('/qalam-knowledge-base/suggest?locale=ar&q='.urlencode('الفاتورة الضريبية'))->assertOk()
        ->assertJson([['title' => 'أين أجد فاتورتي الضريبية؟', 'url' => KnowledgeBase::url($this->invoice, 'ar')]]);
});

it('counts helpful votes once a day and keeps reader notes', function () {
    $this->travel(1)->hours();
    $token = AntiBot::token();
    $this->travel(5)->seconds();

    $this->post('/qalam-knowledge-base/vote/'.$this->refund->id, ['helpful' => '0', 'comment' => '<b>ما ذكرتم</b> رسوم الشحن', '_t' => $token, '_locale' => 'ar'])
        ->assertRedirect(KnowledgeBase::url($this->refund, 'ar').'?voted=1#qkb-feedback');
    $this->post('/qalam-knowledge-base/vote/'.$this->refund->id, ['helpful' => '1', '_t' => $token, '_locale' => 'ar'])->assertRedirect();
    $this->post('/qalam-knowledge-base/vote/'.$this->refund->id, ['helpful' => '1', '_t' => $token, '_website' => 'spam'])->assertRedirect();
    $this->post('/qalam-knowledge-base/vote/'.$this->refund->id, ['helpful' => '1', '_t' => 'forged'])->assertRedirect();

    $fresh = $this->refund->fresh();
    expect([$fresh->helpful_yes, $fresh->helpful_no])->toBe([0, 1])
        ->and(Feedback::query()->sole()->comment)->toBe('ما ذكرتم رسوم الشحن');

    $this->travel(1)->days();
    $next = AntiBot::token();
    $this->travel(5)->seconds();
    $this->post('/qalam-knowledge-base/vote/'.$this->refund->id, ['helpful' => '1', '_t' => $next, '_locale' => 'ar']);
    $this->post('/qalam-knowledge-base/vote/'.$this->refund->id, ['helpful' => '1', '_t' => $next, '_locale' => 'ar']);
    expect($this->refund->fresh()->helpful_yes)->toBe(1)->and($this->refund->fresh()->helpfulPercent())->toBe(50);

    $this->get('/help/'.rawurlencode($this->refund->slug).'?voted=1')->assertSee('شكراً لك');
    $this->post('/qalam-knowledge-base/vote/'.Article::query()->create(['title' => 'مخفية', 'body' => qkbDoc('x'), 'is_published' => false])->id, ['helpful' => '1'])->assertNotFound();

    $this->actingAs(User::factory()->role('admin')->create());
    Livewire::test(\QalamKnowledgeBase\Filament\Resources\Articles\Pages\ListArticles::class)
        ->assertTableActionVisible('feedback', $this->refund)->assertTableActionHidden('feedback', $this->invoice);
    expect(view('qalam-knowledge-base::feedback', ['items' => $this->refund->feedback()->whereNotNull('comment')->get()])->render())->toContain('ما ذكرتم رسوم الشحن');
});

it('suggests articles on the Help Desk page and links back to support', function () {
    $this->get('/help/'.rawurlencode($this->refund->slug))->assertDontSee('تواصل مع الدعم');

    expect(app(PluginManager::class)->activate('qalam-helpdesk'))->toBe([]);

    $this->get('/support')->assertOk()->assertSee('قبل أن تفتح تذكرة')->assertSee('أين أجد فاتورتي الضريبية؟')->assertSee('data-qkb-suggest', false)->assertSee("addEventListener('DOMContentLoaded', init)", false);
    $this->get('/help/'.rawurlencode($this->refund->slug))->assertSee('تواصل مع الدعم')->assertSee(url('/support'), false);

    app(\App\Core\Settings\Settings::class)->set('plugin.qalam-knowledge-base', ['helpdesk_suggest' => false]);
    $this->get('/support')->assertOk()->assertDontSee('قبل أن تفتح تذكرة');
});
