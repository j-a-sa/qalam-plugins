<?php

use App\Core\Settings\Settings;
use App\Models\ActivityLog;
use App\Models\Media;
use App\Models\Menu;
use App\Models\MenuItem;
use App\Models\Post;
use App\Models\User;
use App\Plugins\PluginManager;
use App\Themes\ThemeManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use QalamAiAssistant\Agent\Agent;
use QalamAiAssistant\Agent\AgentTools;
use QalamAiAssistant\Agent\Sections;
use QalamAiAssistant\Agent\SiteBuild;
use QalamAiAssistant\Agent\SiteBuilder;
use QalamAiAssistant\Agent\ToolError;
use QalamAiAssistant\Filament\AgentPage;
use Tests\TestCase;

pest()->extend(TestCase::class)->use(RefreshDatabase::class);

const QAI_BUILD_BUSINESS = 'عيادة أسنان في جدة تقدّم الفحص والتبييض والتقويم بأسلوب هادئ وودود. الهاتف 0126543210 والموقع https://smile.example';

function qaiBuildPlan(array $overrides = []): array
{
    return $overrides + [
        'business' => QAI_BUILD_BUSINESS,
        'site_title' => 'عيادة الابتسامة',
        'tagline' => 'ابتسامة تليق بك',
        'pages' => [
            ['key' => 'home', 'title' => ['ar' => 'الرئيسية', 'en' => 'Home'], 'purpose' => 'تعريف سريع بالعيادة', 'sections' => ['hero', 'features', 'cta']],
            ['key' => 'services', 'title' => ['ar' => 'خدماتنا', 'en' => 'Services'], 'purpose' => 'شرح الخدمات', 'sections' => ['features', 'steps', 'faq']],
            ['key' => 'contact', 'title' => ['ar' => 'تواصل معنا', 'en' => 'Contact'], 'purpose' => 'طرق التواصل', 'sections' => ['icon-list', 'text']],
        ],
        'menu' => ['home', 'services', 'contact'],
        'home' => 'home',
        'colors' => ['primary' => '#0f766e'],
    ];
}

function qaiBuildTool(string $id, string $name, array $input): array
{
    return ['id' => 'msg_'.$id, 'type' => 'message', 'role' => 'assistant', 'stop_reason' => 'tool_use', 'content' => [
        ['type' => 'tool_use', 'id' => $id, 'name' => $name, 'input' => $input],
    ]];
}

function qaiBuildText(string $text, int $tokens = 1500): array
{
    return ['id' => 'msg_text', 'type' => 'message', 'role' => 'assistant', 'stop_reason' => 'end_turn', 'content' => [['type' => 'text', 'text' => $text]], 'usage' => ['input_tokens' => $tokens - 500, 'output_tokens' => 500]];
}

function qaiBuildSections(string $name): array
{
    return [
        ['type' => 'hero', 'eyebrow' => 'عيادة أسنان في جدة', 'heading' => $name.': ابتسامة صحية', 'text' => 'رعاية هادئة لأسنانك.', 'primary_label' => 'احجز موعدك', 'primary_url' => 'page:contact', 'secondary_label' => 'خدماتنا', 'secondary_url' => 'page:services'],
        ['type' => 'features', 'heading' => 'ما نقدمه', 'items' => [
            ['icon' => '🦷', 'title' => 'الفحص', 'text' => 'فحص شامل للأسنان.'],
            ['icon' => '✨', 'title' => 'التبييض', 'text' => 'تبييض آمن.', 'url' => 'page:services'],
            ['title' => 'التقويم', 'text' => 'تقويم بخطة واضحة.'],
        ]],
        ['type' => 'steps', 'heading' => 'كيف تبدأ', 'items' => [['title' => 'احجز', 'text' => 'اختر الموعد.'], ['title' => 'احضر', 'text' => 'نستقبلك في العيادة.']]],
        ['type' => 'icon-list', 'heading' => 'تواصل معنا', 'items' => [['icon' => 'phone', 'title' => 'الهاتف', 'text' => '[[رقم الهاتف]]'], ['icon' => 'location', 'title' => 'العنوان', 'text' => '[[عنوان العيادة]]']]],
        ['type' => 'text', 'heading' => 'عن العيادة', 'body' => "نهتم براحتك.\n\nنشرح لك كل خطوة.", 'bullets' => ['هدوء', 'وضوح']],
        ['type' => 'faq', 'heading' => 'أسئلة شائعة', 'items' => [['question' => 'هل التبييض آمن؟', 'answer' => 'نعم، بإشراف الطبيب.'], ['question' => 'كم تستغرق الجلسة؟', 'answer' => '[[مدة الجلسة]]']]],
        ['type' => 'cta', 'heading' => 'جاهز لابتسامة جديدة؟', 'text' => 'نسعد بزيارتك.', 'primary_label' => 'تواصل معنا', 'primary_url' => 'page:contact'],
    ];
}

function qaiBuildPage(string $name, array $locales = ['ar'], ?array $sections = null, array $extra = []): array
{
    $copy = [];

    foreach ($locales as $locale) {
        $copy[$locale] = ['title' => $name.' '.$locale, 'excerpt' => 'ملخص '.$name, 'seo_title' => $name, 'seo_description' => 'وصف '.$name, 'status' => 'published', 'sections' => $sections ?? qaiBuildSections($name)];
    }

    return qaiBuildText((string) json_encode($copy + $extra + ['todo' => ['أضف رقم الهاتف']], JSON_UNESCAPED_UNICODE));
}

function qaiBuildFake(array ...$replies): void
{
    $sequence = Http::sequence();

    foreach ($replies as $reply) {
        is_int($reply['status'] ?? null) ? $sequence->push($reply['body'], $reply['status']) : $sequence->push($reply);
    }

    Http::fake(['api.anthropic.com/*' => $sequence->whenEmpty(Http::response(qaiBuildText('حاضر.')))]);
}

function qaiBuildRequests(): array
{
    return Http::recorded()->map(fn (array $pair) => $pair[0])->values()->all();
}

/** Sends the prompt, approves the plan and returns the agent with its build ready to write pages. */
function qaiBuildStart(User $user, array $plan): Agent
{
    $agent = new Agent(Agent::fresh(), $user);
    $agent->send('ابنِ لي موقعاً لعيادة أسنان');
    $agent->approve();

    return $agent;
}

function qaiBuildRun(Agent $agent, int $steps): SiteBuild
{
    foreach (range(1, $steps) as $i) {
        $agent->advance();
    }

    return SiteBuild::query()->findOrFail($agent->state['build']);
}

function qaiBuildNodes(Post $post): array
{
    return array_map(fn (array $node) => $node['type'] === 'customBlock' ? $node['attrs']['id'] : $node['type'], $post->content['content']);
}

beforeEach(function () {
    Storage::fake('uploads');
    expect(app(PluginManager::class)->activate('qalam-ai-assistant'))->toBe([]);
    \App\Core\Ai\Connection::save('test-key');
    app(Settings::class)->setMany(['plugin.qalam-ai-assistant' => ['model' => 'claude-sonnet-5-5', 'voice' => ''], 'general.site_title' => 'Old title']);
    $this->admin = User::factory()->role('admin')->create();
    $this->settings = app(Settings::class);
    RateLimiter::clear('qalam-ai-site-build-starts:'.$this->admin->id);
});

it('builds a site: plan, approval, draft pages made of sections, then the menu, home page and colours as separate approvals', function () {
    expect(app(PluginManager::class)->activate('qalam-sections'))->toBe([]);
    qaiBuildFake(
        qaiBuildTool('p1', 'propose_site_plan', qaiBuildPlan()),
        qaiBuildText('بدأ بناء الموقع.'),
        qaiBuildPage('الرئيسية'),
        qaiBuildPage('خدماتنا'),
        qaiBuildPage('تواصل معنا'),
    );
    $this->actingAs($this->admin);

    $page = Livewire::test(AgentPage::class)->set('prompt', 'ابنِ لي موقعاً لعيادة أسنان في جدة')->call('send')
        ->assertSee(__('qalam-ai-assistant::messages.agent_tools.propose_site_plan'))
        ->assertSee('عيادة الابتسامة')->assertSee('خدماتنا')->assertSee(__('qalam-ai-assistant::messages.build_format_sections'));

    expect(Post::query()->count())->toBe(0)
        ->and(SiteBuild::query()->count())->toBe(0)
        ->and(Menu::query()->count())->toBe(0)
        ->and($page->get('state')['pending']['name'])->toBe('propose_site_plan')
        ->and($page->get('planEdits')['pages'])->toHaveKeys(['home', 'services', 'contact']);

    $page->call('approve')->assertSee('بدأ بناء الموقع.')->assertSee(__('qalam-ai-assistant::messages.build_heading'));

    $build = SiteBuild::query()->sole();

    expect($build->status)->toBe(SiteBuild::BUILDING)
        ->and(Post::query()->count())->toBe(0)
        ->and(ActivityLog::query()->where('action', 'ai_agent.propose_site_plan')->where('subject', 'ai_build:'.$build->id)->exists())->toBeTrue();

    $page->call('buildStep');

    expect(Post::query()->count())->toBe(1)
        ->and($build->fresh()->status)->toBe(SiteBuild::BUILDING)
        ->and($page->get('state')['pending'])->toBeNull();

    $page->call('buildStep')->call('buildStep');

    $pages = Post::query()->orderBy('id')->get();
    $home = $pages[0];
    $services = $pages[1];

    expect($pages)->toHaveCount(3)
        ->and($pages->pluck('status')->unique()->all())->toBe([Post::DRAFT])
        ->and($pages->pluck('type')->unique()->all())->toBe([Post::TYPE_PAGE])
        ->and($pages->pluck('published_at')->filter()->all())->toBe([])
        ->and($pages->pluck('author_id')->unique()->all())->toBe([$this->admin->id])
        ->and($pages->pluck('title')->all())->toBe(['الرئيسية', 'خدماتنا', 'تواصل معنا'])
        ->and($pages->pluck('slug')->all())->toBe(['home', 'services', 'contact'])
        ->and(qaiBuildNodes($home))->toBe(['qalam-section-hero', 'qalam-section-features', 'qalam-section-steps', 'qalam-section-icon-list', 'heading', 'paragraph', 'paragraph', 'bulletList', 'heading', 'qalam-faq', 'qalam-section-cta'])
        ->and($home->content['content'][0]['attrs']['config'])->toMatchArray(['heading' => 'الرئيسية: ابتسامة صحية', 'primary_url' => '/contact', 'secondary_url' => '/services', 'layout' => 'center'])
        ->and($home->content['content'][1]['attrs']['config']['items'][1]['url'])->toBe('/services')
        ->and($home->content_html)->toContain('data-qalam-section="hero"')->toContain('data-qalam-section="features"')->toContain('data-qalam-section="cta"')->toContain('href="/contact"')
        ->and($home->excerpt)->toBe('ملخص الرئيسية')
        ->and($home->meta_description)->toBe('وصف الرئيسية')
        ->and(\QalamSections\Faq\Faq::query()->where('group', 'site-'.$build->id.'-services')->pluck('question')->all())->toBe(['هل التبييض آمن؟', 'كم تستغرق الجلسة؟'])
        ->and(app(\App\Core\Content\ContentRenderer::class)->render($services->content))->toContain('data-qalam-faq="site-'.$build->id.'-services"')
        ->and(ActivityLog::query()->where('action', 'ai_agent.build_page')->pluck('subject')->all())->toBe($pages->map(fn (Post $post) => 'post:'.$post->id)->all())
        ->and($this->settings->get('general.site_title'))->toBe('Old title')
        ->and(Menu::query()->count())->toBe(0);

    $build->refresh();

    expect($build->status)->toBe(SiteBuild::DONE)
        ->and(array_column($build->followups, 'label'))->toBe(['identity', 'menu', 'home', 'colors'])
        ->and($build->tokens)->toBe(4500)
        ->and($page->get('state')['pending'])->name->toBe('update_settings')->followup->toBe(0);

    $page->assertSee(__('qalam-ai-assistant::messages.build_todo'))->assertSee('رقم الهاتف')->assertSee('عنوان العيادة')->assertSee('مدة الجلسة')
        ->assertSee(\App\Filament\Resources\Pages\PageResource::getUrl('edit', ['record' => $home]))
        ->assertSee(\QalamSections\Visual\VisualEditor::urlFor($home))
        ->assertSee(__('qalam-ai-assistant::messages.build_publish_help'));

    $page->call('approve');

    expect($this->settings->get('general.site_title'))->toBe('عيادة الابتسامة')
        ->and($this->settings->get('general.tagline'))->toBe('ابتسامة تليق بك')
        ->and(Menu::query()->count())->toBe(0)
        ->and($page->get('state')['pending'])->name->toBe('update_menu');

    $page->assertSee('1. الرئيسية → '.__('content.menus.types.page').': الرئيسية (#'.$home->id.')')->assertSee('3. تواصل معنا → '.__('content.menus.types.page').': تواصل معنا (#'.$pages[2]->id.')')->call('approve');

    $menu = Menu::query()->where('location', 'primary')->where('locale', 'ar')->sole();

    expect($menu->items()->orderBy('sort')->pluck('target_id')->all())->toBe($pages->pluck('id')->all())
        ->and($menu->items()->pluck('type')->unique()->all())->toBe(['page'])
        ->and($this->settings->get('reading.front_page'))->not->toBe('page')
        ->and($page->get('state')['pending'])->name->toBe('update_settings')
        ->and(collect($page->get('state')['pending']['preview']['changes'])->firstWhere('field', 'reading.front_page_id')['after'])->toContain('الرئيسية')->toContain(__('qalam-ai-assistant::messages.agent_draft_page'));

    $page->call('approve');

    expect($this->settings->get('reading.front_page'))->toBe('page')
        ->and($this->settings->get('reading.front_page_id'))->toBe($home->id)
        ->and($page->get('state')['pending'])->name->toBe('update_theme');

    $page->call('reject');

    $themes = app(ThemeManager::class);

    expect($themes->tokens($themes->active())['colors']['primary'])->toBe('#0f3d3e')
        ->and($page->get('state')['pending'])->toBeNull()
        ->and(array_column($build->fresh()->followups, 'status'))->toBe(['applied', 'applied', 'applied', 'rejected'])
        ->and(Post::query()->where('status', '!=', Post::DRAFT)->count())->toBe(0)
        ->and(ActivityLog::query()->where('action', 'like', 'ai_agent.%')->orderBy('id')->pluck('action')->all())->toBe([
            'ai_agent.propose_site_plan', 'ai_agent.build_page', 'ai_agent.build_page', 'ai_agent.build_page', 'ai_agent.build_finished',
            'ai_agent.update_settings', 'ai_agent.update_menu', 'ai_agent.update_settings',
        ])
        ->and(qaiBuildRequests())->toHaveCount(5);

    $this->get('/')->assertOk();
});

it('lets the admin edit the plan before approving it', function () {
    qaiBuildFake(qaiBuildTool('p1', 'propose_site_plan', qaiBuildPlan()));
    $this->actingAs($this->admin);

    Livewire::test(AgentPage::class)->set('prompt', 'ابنِ لي موقعاً')->call('send')
        ->set('planEdits.site_title', 'عيادة النور')
        ->set('planEdits.pages.services.title', 'علاجاتنا')
        ->set('planEdits.pages.contact.include', false)
        ->call('approve');

    $build = SiteBuild::query()->sole();

    expect(array_column($build->pages, 'key'))->toBe(['home', 'services'])
        ->and($build->pages[1]['title']['ar'])->toBe('علاجاتنا')
        ->and($build->plan['site_title'])->toBe('عيادة النور')
        ->and($build->plan['menu'])->toBe(['home', 'services']);
});

it('writes plain rich text when Qalam Page Sections is not active', function () {
    qaiBuildFake(qaiBuildTool('p1', 'propose_site_plan', qaiBuildPlan(['pages' => [qaiBuildPlan()['pages'][0], qaiBuildPlan()['pages'][2]], 'menu' => ['home'], 'colors' => []])), qaiBuildText('بدأ.'), qaiBuildPage('الرئيسية'));
    $this->actingAs($this->admin);

    $agent = qaiBuildStart($this->admin, qaiBuildPlan());
    $build = qaiBuildRun($agent, 1);
    $post = Post::query()->sole();

    expect($build->plan['blocks'])->toBeFalse()
        ->and($post->content_html)->not->toContain('/services')
        ->and(json_encode($post->content))->not->toContain('customBlock')
        ->and(array_unique(qaiBuildNodes($post)))->each->toBeIn(['heading', 'paragraph', 'bulletList', 'orderedList'])
        ->and($post->content_html)->toContain('<h2>الرئيسية: ابتسامة صحية</h2>')->toContain('<a href="/contact">احجز موعدك</a>')->toContain('<h3>هل التبييض آمن؟</h3>')
        ->and($post->status)->toBe(Post::DRAFT);

    $this->actingAs($this->admin);
    Livewire::test(AgentPage::class)->assertSee(\App\Filament\Resources\Pages\PageResource::getUrl('edit', ['record' => $post]))->assertDontSee('qalam-sections/visual');
});

it('adds a linked English draft on a multilingual site', function () {
    app(\App\Core\Settings\Settings::class)->set('languages.enabled', ['ar', 'en']);
    qaiBuildFake(qaiBuildTool('p1', 'propose_site_plan', qaiBuildPlan(['pages' => [qaiBuildPlan()['pages'][1]], 'menu' => ['services'], 'home' => null, 'colors' => [], 'site_title' => '', 'tagline' => ''])), qaiBuildText('بدأ.'), qaiBuildPage('خدماتنا', ['ar', 'en']));
    $this->actingAs($this->admin);

    $agent = qaiBuildStart($this->admin, qaiBuildPlan());
    $build = qaiBuildRun($agent, 1);
    $arabic = Post::query()->where('locale', 'ar')->sole();
    $english = Post::query()->where('locale', 'en')->sole();

    expect($build->plan['locales'])->toBe(['ar', 'en'])
        ->and($arabic->translation_group)->not->toBeNull()->toBe($english->translation_group)
        ->and($arabic->title)->toBe('خدماتنا')
        ->and($english->title)->toBe('Services')
        ->and($english->slug)->toBe('services-en')
        ->and([$arabic->status, $english->status])->toBe([Post::DRAFT, Post::DRAFT])
        ->and(\App\Core\Content\Translations::of($arabic, false)->keys()->sort()->values()->all())->toBe(['ar', 'en'])
        ->and(array_column($build->followups, 'locale'))->toBe(['ar', 'en'])
        ->and(qaiBuildRequests()[2]['messages'][0]['content'])->toContain('ar (العربية), en (English)');
});

it('never publishes, whatever the model returns', function () {
    qaiBuildFake(
        qaiBuildTool('p1', 'propose_site_plan', qaiBuildPlan(['pages' => [['key' => 'home', 'title' => 'الرئيسية', 'sections' => ['hero'], 'status' => 'published', 'publish' => true]], 'menu' => ['home'], 'colors' => [], 'publish' => true, 'status' => 'published'])),
        qaiBuildText('بدأ.'),
        qaiBuildPage('الرئيسية', ['ar'], [['type' => 'hero', 'heading' => 'أهلاً', 'status' => 'published']], ['status' => 'published', 'publish' => true, 'published_at' => '2020-01-01']),
    );
    $this->actingAs($this->admin);

    $agent = qaiBuildStart($this->admin, qaiBuildPlan());
    qaiBuildRun($agent, 1);

    while ($agent->state['pending'] !== null) {
        $agent->approve();
    }

    $post = Post::query()->sole();

    expect($post->status)->toBe(Post::DRAFT)
        ->and($post->published_at)->toBeNull()
        ->and(Post::query()->published()->count())->toBe(0)
        ->and($this->settings->get('reading.front_page_id'))->toBe($post->id);

    $this->get('/')->assertOk()->assertDontSee('أهلاً');
});

it('refuses a plan with more than eight pages or with unknown parts', function (array $overrides, string $message) {
    qaiBuildFake(qaiBuildTool('p1', 'propose_site_plan', qaiBuildPlan($overrides)));
    $this->actingAs($this->admin);

    $agent = new Agent(Agent::fresh(), $this->admin);
    $agent->send('ابنِ لي موقعاً');
    $messages = qaiBuildRequests()[1]['messages'];

    expect(end($messages)['content'][0])->is_error->toBeTrue()->content->toContain($message)
        ->and($agent->state['pending'])->toBeNull()
        ->and(SiteBuild::query()->count())->toBe(0)
        ->and(Post::query()->count())->toBe(0);
})->with([
    'nine pages' => [['pages' => array_map(fn (int $i) => ['key' => 'page-'.$i, 'title' => 'صفحة '.$i, 'sections' => ['hero']], range(1, 9)), 'menu' => [], 'home' => null], 'at most 8 pages'],
    'unknown section type' => [['pages' => [['key' => 'home', 'title' => 'الرئيسية', 'sections' => ['hero', 'testimonials']]], 'menu' => ['home']], 'sections'],
    'invented statistics section' => [['pages' => [['key' => 'home', 'title' => 'الرئيسية', 'sections' => ['stats']]], 'menu' => ['home']], 'sections'],
    'bad page key' => [['pages' => [['key' => '../admin', 'title' => 'الرئيسية', 'sections' => ['hero']]], 'menu' => [], 'home' => null], 'key'],
    'undeclared colour' => [['colors' => ['hacker' => '#000000']], 'colour'],
    'no business description' => [['business' => ''], 'business'],
    'menu with an unknown page' => [['menu' => ['home', 'pricing']], 'menu'],
]);

it('keeps the drafts already made when a page fails, creates nothing half-way and resumes', function () {
    expect(app(PluginManager::class)->activate('qalam-sections'))->toBe([]);
    qaiBuildFake(
        qaiBuildTool('p1', 'propose_site_plan', qaiBuildPlan()),
        qaiBuildText('بدأ.'),
        qaiBuildPage('الرئيسية'),
        ['status' => 500, 'body' => ['error' => ['message' => 'Overloaded']]],
        qaiBuildText('this is not JSON'),
        qaiBuildPage('خدماتنا'),
        qaiBuildPage('تواصل معنا', ['ar'], [['type' => 'unknown', 'heading' => 'x']]),
        qaiBuildPage('تواصل معنا'),
    );
    $this->actingAs($this->admin);

    $page = Livewire::test(AgentPage::class)->set('prompt', 'ابنِ لي موقعاً')->call('send')->call('approve')->call('buildStep')->call('buildStep');
    $build = SiteBuild::query()->sole();

    expect($build->status)->toBe(SiteBuild::PAUSED)
        ->and(array_column($build->pages, 'status'))->toBe(['done', 'failed', 'pending'])
        ->and($build->pages[1]['error'])->toContain('Overloaded')
        ->and(Post::query()->pluck('title')->all())->toBe(['الرئيسية'])
        ->and(\QalamSections\Faq\Faq::query()->where('group', 'like', 'site-'.$build->id.'-%')->pluck('group')->unique()->all())->toBe(['site-'.$build->id.'-home'])
        ->and($build->followups)->toBe([])
        ->and($page->get('state')['pending'])->toBeNull();

    $page->assertSee(__('qalam-ai-assistant::messages.build_resume'))->assertSee('Overloaded')
        ->assertSee(\App\Filament\Resources\Pages\PageResource::getUrl('edit', ['record' => Post::query()->sole()]))
        ->call('buildStep');

    expect(qaiBuildRequests())->toHaveCount(4)
        ->and(Post::query()->count())->toBe(1);

    $page->call('resumeBuild')->call('buildStep');

    expect($build->fresh()->status)->toBe(SiteBuild::PAUSED)
        ->and($build->fresh()->pages[1])->status->toBe('failed')->tries->toBe(2)
        ->and(Post::query()->count())->toBe(1);

    $page->call('resumeBuild')->call('buildStep')->call('buildStep');

    expect($build->fresh()->status)->toBe(SiteBuild::PAUSED)
        ->and(array_column($build->fresh()->pages, 'status'))->toBe(['done', 'done', 'failed'])
        ->and(Post::query()->pluck('title')->all())->toBe(['الرئيسية', 'خدماتنا'])
        ->and(\QalamSections\Faq\Faq::query()->where('group', 'site-'.$build->id.'-contact')->count())->toBe(0);

    $page->call('resumeBuild')->call('buildStep');

    expect($build->fresh()->status)->toBe(SiteBuild::DONE)
        ->and(Post::query()->pluck('title')->all())->toBe(['الرئيسية', 'خدماتنا', 'تواصل معنا'])
        ->and(Post::query()->where('status', '!=', Post::DRAFT)->count())->toBe(0)
        ->and($page->get('state')['pending'])->name->toBe('update_settings');
});

it('finishes a paused build with the pages it wrote and stops at the token budget', function () {
    qaiBuildFake(
        qaiBuildTool('p1', 'propose_site_plan', qaiBuildPlan(['colors' => [], 'site_title' => '', 'tagline' => ''])),
        qaiBuildText('بدأ.'),
        qaiBuildText((string) json_encode(['ar' => ['sections' => [['type' => 'cta', 'heading' => 'أهلاً']]]], JSON_UNESCAPED_UNICODE), SiteBuilder::MAX_TOKENS),
    );
    $this->actingAs($this->admin);

    $agent = qaiBuildStart($this->admin, qaiBuildPlan());
    $build = qaiBuildRun($agent, 2);

    expect($build->status)->toBe(SiteBuild::DONE)
        ->and($build->tokens)->toBe(SiteBuilder::MAX_TOKENS)
        ->and(array_column($build->pages, 'status'))->toBe(['done', 'pending', 'pending'])
        ->and($build->result['note'])->toContain(number_format(SiteBuilder::MAX_TOKENS))
        ->and(qaiBuildRequests())->toHaveCount(3)
        ->and(array_column($build->followups, 'label'))->toBe(['menu', 'home'])
        ->and($build->followups[0]['input']['operations'])->toHaveCount(1);

    qaiBuildRun($agent, 3);

    expect(qaiBuildRequests())->toHaveCount(3)
        ->and(Post::query()->count())->toBe(1);
});

it('undoes a build: drafts to the trash and settings back, skipping what changed since', function () {
    expect(app(PluginManager::class)->activate('qalam-sections'))->toBe([]);
    $existing = Menu::query()->create(['name' => 'Main', 'location' => 'primary', 'locale' => 'ar']);
    $kept = $existing->items()->create(['sort' => 1, 'type' => 'custom', 'label' => 'المدونة', 'url' => '/blog']);
    $this->settings->set('general.tagline', 'Old tagline');
    qaiBuildFake(qaiBuildTool('p1', 'propose_site_plan', qaiBuildPlan()), qaiBuildText('بدأ.'), qaiBuildPage('الرئيسية'), qaiBuildPage('خدماتنا'), qaiBuildPage('تواصل معنا'));
    $this->actingAs($this->admin);

    $agent = qaiBuildStart($this->admin, qaiBuildPlan());
    $build = qaiBuildRun($agent, 3);

    while ($agent->state['pending'] !== null) {
        $agent->approve();
    }

    $themes = app(ThemeManager::class);
    [$home, $services, $contact] = Post::query()->orderBy('id')->get()->all();

    expect($this->settings->get('general.site_title'))->toBe('عيادة الابتسامة')
        ->and($this->settings->get('reading.front_page_id'))->toBe($home->id)
        ->and($themes->tokens($themes->active())['colors']['primary'])->toBe('#0f766e')
        ->and($existing->items()->count())->toBe(4)
        ->and(\QalamSections\Faq\Faq::query()->count())->toBe(6);

    $services->update(['title' => 'خدماتنا المميزة']);
    $this->settings->set('general.tagline', 'شعار كتبته بنفسي');
    $added = $existing->items()->where('target_id', $contact->id)->sole();
    $added->update(['label' => 'اتصل بنا']);

    $page = Livewire::test(AgentPage::class)->assertSee(__('qalam-ai-assistant::messages.build_undo'))->call('undoBuild');
    $result = $build->fresh()->result['undo'];

    expect($build->fresh()->status)->toBe(SiteBuild::UNDONE)
        ->and($result['trashed'])->toBe(2)
        ->and($result['skipped'])->toContain('خدماتنا المميزة')->toContain(__('qalam-ai-assistant::messages.agent_settings.general_tagline'))->toHaveCount(3)
        ->and(Post::query()->pluck('id')->all())->toBe([$services->id])
        ->and(Post::onlyTrashed()->pluck('id')->all())->toBe([$home->id, $contact->id])
        ->and($services->fresh()->status)->toBe(Post::DRAFT)
        ->and($this->settings->get('general.site_title'))->toBe('Old title')
        ->and($this->settings->get('general.tagline'))->toBe('شعار كتبته بنفسي')
        ->and($this->settings->get('reading.front_page'))->not->toBe('page')
        ->and($themes->tokens($themes->active())['colors']['primary'])->toBe('#0f3d3e')
        ->and($existing->items()->orderBy('sort')->pluck('id')->all())->toBe([$kept->id, $added->id])
        ->and(\QalamSections\Faq\Faq::query()->pluck('group')->unique()->values()->all())->toBe(['site-'.$build->id.'-services'])
        ->and(ActivityLog::query()->where('action', 'ai_agent.build_undo')->where('subject', 'ai_build:'.$build->id)->sole()->properties['trashed'])->toBe(2);

    $page->assertSee('خدماتنا المميزة')->assertDontSee(__('qalam-ai-assistant::messages.build_undo_confirm'));

    $again = (new SiteBuilder($this->admin))->undo($build->fresh());

    expect($again['trashed'])->toBe(2)
        ->and(Post::onlyTrashed()->count())->toBe(2);
});

it('cleans links, HTML and invented contact details out of generated sections', function () {
    expect(app(PluginManager::class)->activate('qalam-sections'))->toBe([]);
    Storage::disk('uploads')->put('2026/12/clinic.jpg', 'image');
    $image = Media::query()->create(['disk' => 'uploads', 'path' => '2026/12/clinic.jpg', 'filename' => 'clinic.jpg', 'original_name' => 'clinic.jpg', 'mime' => 'image/jpeg', 'size' => 5]);
    $sections = [
        ['type' => 'hero', 'heading' => 'أهلاً <script>alert(1)</script><img src=x onerror=alert(2)>بكم', 'text' => "اتصل على 0551234567 أو 0126543210\nأو راسلنا fake@invented.example", 'primary_label' => 'اضغط', 'primary_url' => 'javascript:alert(1)', 'secondary_label' => 'موقعنا', 'secondary_url' => 'https://smile.example/book', 'image' => 'https://evil.example/tracker.png', 'layout' => 'cover', 'css_class' => 'x" onload="y', 'background' => 'url(javascript:1)', 'bg_image' => 'https://evil.example/bg.png'],
        ['type' => 'hero', 'heading' => 'صورة من المكتبة', 'image' => $image->id, 'layout' => 'split'],
        ['type' => 'features', 'heading' => 'روابط', 'items' => [
            ['title' => 'خارجي', 'url' => 'https://evil.example/phish'],
            ['title' => 'بيانات', 'url' => 'data:text/html;base64,PHNjcmlwdD4='],
            ['title' => 'نسبي', 'url' => '/blog'],
            ['title' => 'مزدوج', 'url' => '//evil.example'],
            ['title' => 'هاتف', 'url' => 'tel:0551234567'],
            ['title' => '<b onmouseover="x()">غامق</b>', 'text' => '&lt;script&gt;alert(3)&lt;/script&gt;نص'],
        ]],
        ['type' => 'icon-list', 'items' => [['icon' => '<svg onload=alert(4)>', 'title' => 'اتصل', 'url' => 'tel:0126543210'], ['icon' => 'mail', 'title' => 'راسلنا', 'url' => 'mailto:fake@invented.example']]],
        ['type' => 'cta', 'heading' => 'تواصل', 'primary_label' => 'صفحة مجهولة', 'primary_url' => 'page:nowhere', 'secondary_label' => 'تواصل', 'secondary_url' => 'page:contact'],
        ['type' => 'pricing', 'heading' => 'أسعار مخترعة', 'plans' => [['name' => 'ذهبي', 'price' => '999']]],
        ['type' => 'stats', 'items' => [['value' => '+5000', 'label' => 'عميل']]],
        'not a section',
    ];
    qaiBuildFake(qaiBuildTool('p1', 'propose_site_plan', qaiBuildPlan(['pages' => [qaiBuildPlan()['pages'][0], qaiBuildPlan()['pages'][2]], 'menu' => ['home'], 'home' => null, 'colors' => []])), qaiBuildText('بدأ.'), qaiBuildPage('الرئيسية', ['ar'], $sections));
    $this->actingAs($this->admin);

    $agent = qaiBuildStart($this->admin, qaiBuildPlan());
    $build = qaiBuildRun($agent, 1);
    $post = Post::query()->sole();
    $nodes = $post->content['content'];
    $json = json_encode($post->content, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    $hero = $nodes[0]['attrs']['config'];
    $cards = $nodes[2]['attrs']['config']['items'];

    expect(qaiBuildNodes($post))->toBe(['qalam-section-hero', 'qalam-section-hero', 'qalam-section-features', 'qalam-section-icon-list', 'qalam-section-cta'])
        ->and($hero)->toBe(['heading' => 'أهلاً alert(1)بكم', 'text' => "اتصل على [[رقم الهاتف]] أو 0126543210\nأو راسلنا [[البريد الإلكتروني]]", 'secondary_label' => 'موقعنا', 'secondary_url' => 'https://smile.example/book', 'layout' => 'center'])
        ->and($nodes[1]['attrs']['config'])->toMatchArray(['image' => '2026/12/clinic.jpg', 'layout' => 'split'])
        ->and(array_map(fn (array $item) => $item['url'] ?? null, $cards))->toBe([null, null, '/blog', null, null, null])
        ->and($cards[5])->toBe(['title' => 'غامق', 'text' => 'alert(3)نص'])
        ->and($nodes[3]['attrs']['config']['items'])->toBe([['icon' => 'check', 'title' => 'اتصل', 'url' => 'tel:0126543210'], ['icon' => 'mail', 'title' => 'راسلنا']])
        ->and($nodes[4]['attrs']['config'])->toBe(['heading' => 'تواصل', 'secondary_label' => 'تواصل', 'secondary_url' => '/contact'])
        ->and($json)->not->toContain('evil.example')->not->toContain('javascript:')->not->toContain('data:text')->not->toContain('<script')->not->toContain('onerror')->not->toContain('onload')->not->toContain('0551234567')->not->toContain('invented.example')->not->toContain('999')->not->toContain('5000')
        ->and($post->content_html)->not->toContain('<script')->not->toContain('javascript:')->not->toContain('evil.example')->not->toContain('onerror')
        ->and($post->content_html)->toContain('href="https://smile.example/book"')->toContain('href="tel:0126543210"')
        ->and($build->pages[0]['todo'])->toContain('رقم الهاتف')->toContain('البريد الإلكتروني')->toContain('أضف رقم الهاتف');

    $clean = new Sections('en', 'Call 0126543210 or write to info@smile.example. Site: https://smile.example', ['about' => '/about'], null, []);

    expect($clean->link('page:about'))->toBe('/about')
        ->and($clean->link('page:missing'))->toBeNull()
        ->and($clean->link('/pricing?x=1#top'))->toBe('/pricing?x=1#top')
        ->and($clean->link('#faq'))->toBe('#faq')
        ->and($clean->link('mailto:info@smile.example'))->toBe('mailto:info@smile.example')
        ->and($clean->link('mailto:other@smile.example'))->toBeNull()
        ->and($clean->link('tel:+966126543210'))->toBeNull()
        ->and($clean->link('https://smile.example/x'))->toBe('https://smile.example/x')
        ->and($clean->link('https://smile.example.evil.test/x'))->toBeNull()
        ->and($clean->link(" java\tscript:alert(1)"))->toBeNull()
        ->and($clean->link('JAVASCRIPT:alert(1)'))->toBeNull()
        ->and($clean->link('vbscript:x'))->toBeNull()
        ->and($clean->link('/a"onclick="x'))->toBeNull()
        ->and($clean->link('mailto:info@smile.example', true))->toBeNull()
        ->and($clean->link(['/x']))->toBeNull()
        ->and($clean->text('Call +966 55 123 4567 now', 100))->toBe('Call [[phone number]] now')
        ->and($clean->text('Since 2015 we served 12 teams', 100))->toBe('Since 2015 we served 12 teams')
        ->and($clean->text(str_repeat('a', 50).' [[phone number]]', 60))->toBe(str_repeat('a', 50))
        ->and($clean->nodes([['type' => 'hero', 'heading' => 'Hi <b>there</b>', 'primary_label' => 'Go', 'primary_url' => 'javascript:x']]))->toHaveCount(1)
        ->and(json_encode($clean->nodes([['type' => 'hero', 'heading' => 'Hi <b>there</b>', 'primary_label' => 'Go', 'primary_url' => 'javascript:x']])))->not->toContain('javascript')->not->toContain('<b>')->not->toContain('customBlock');
});

it('limits how many builds a user may start in an hour', function () {
    $plan = qaiBuildPlan(['pages' => [qaiBuildPlan()['pages'][0]], 'menu' => ['home'], 'colors' => []]);
    $tools = new AgentTools($this->admin);
    $this->actingAs($this->admin);

    foreach (range(1, SiteBuilder::BUILDS_PER_HOUR) as $i) {
        $tools->write('propose_site_plan', $plan);
    }

    expect(fn () => $tools->write('propose_site_plan', $plan))->toThrow(ToolError::class, 'Too many site builds')
        ->and(SiteBuild::query()->count())->toBe(SiteBuilder::BUILDS_PER_HOUR);

    $other = User::factory()->role('admin')->create();
    (new AgentTools($other))->write('propose_site_plan', $plan);

    expect(SiteBuild::query()->count())->toBe(SiteBuilder::BUILDS_PER_HOUR + 1);
});

it('lets only users who may manage pages build, only their own builds, and never on the demo', function () {
    $author = User::factory()->role('author')->create();
    $editor = User::factory()->role('editor')->create();
    $plan = qaiBuildPlan(['pages' => [qaiBuildPlan()['pages'][0]], 'menu' => ['home']]);
    Http::fake(['api.anthropic.com/*' => Http::response(qaiBuildPage('الرئيسية'))]);

    expect(fn () => (new AgentTools($author))->preview('propose_site_plan', $plan))->toThrow(ToolError::class, 'may not');

    (new AgentTools($editor))->write('propose_site_plan', $plan);
    $build = SiteBuild::query()->sole();

    expect((new SiteBuilder($this->admin))->find($build->id))->toBeNull()
        ->and(fn () => (new SiteBuilder($this->admin))->step($build))->toThrow(ToolError::class, 'another user')
        ->and(fn () => (new SiteBuilder($this->admin))->undo($build))->toThrow(ToolError::class, 'another user');

    config(['qalam.demo.enabled' => true]);

    expect(fn () => (new SiteBuilder($editor))->step($build))->toThrow(ToolError::class, 'demo')
        ->and(fn () => (new SiteBuilder($editor))->undo($build))->toThrow(ToolError::class, 'demo')
        ->and(fn () => (new AgentTools($editor))->write('propose_site_plan', $plan))->toThrow(ToolError::class, 'demo');

    Http::assertNothingSent();
    config(['qalam.demo.enabled' => false]);

    $build = (new SiteBuilder($editor))->step($build);

    expect($build->status)->toBe(SiteBuild::DONE)
        ->and(Post::query()->sole()->author_id)->toBe($editor->id)
        ->and(collect($build->followups)->pluck('status', 'label')->all())->toBe(['identity' => 'skipped', 'menu' => 'pending', 'home' => 'skipped', 'colors' => 'skipped']);
});

it('shows an unfinished build again when the page is reopened', function () {
    qaiBuildFake(qaiBuildTool('p1', 'propose_site_plan', qaiBuildPlan(['pages' => [qaiBuildPlan()['pages'][0]], 'menu' => ['home'], 'home' => null, 'colors' => [], 'site_title' => '', 'tagline' => ''])), qaiBuildText('بدأ.'), qaiBuildPage('الرئيسية'));
    $this->actingAs($this->admin);

    $agent = qaiBuildStart($this->admin, qaiBuildPlan());
    $build = qaiBuildRun($agent, 1);

    $page = Livewire::test(AgentPage::class)->assertSee(__('qalam-ai-assistant::messages.build_heading'))->assertSee('الرئيسية');

    expect($page->get('state')['build'])->toBe($build->id)
        ->and($page->get('state')['pending'])->name->toBe('update_menu')->build->toBe($build->id);

    $page->call('restart');

    expect($page->get('state')['pending'])->name->toBe('update_menu');

    $page->call('undoBuild');

    expect($page->get('state')['pending'])->toBeNull()
        ->and(Post::query()->count())->toBe(0);

    Livewire::test(AgentPage::class)->assertDontSee(__('qalam-ai-assistant::messages.build_heading'));
});

it('applies a follow-up change once, and never after the build was undone', function () {
    qaiBuildFake(qaiBuildTool('p1', 'propose_site_plan', qaiBuildPlan(['pages' => [qaiBuildPlan()['pages'][0]], 'menu' => ['home'], 'colors' => []])), qaiBuildText('بدأ.'), qaiBuildPage('الرئيسية'));
    $this->actingAs($this->admin);

    $agent = qaiBuildStart($this->admin, qaiBuildPlan());
    $build = qaiBuildRun($agent, 1);
    $identity = $agent->state;

    expect($identity['pending'])->name->toBe('update_settings')->followup->toBe(0);

    $agent->approve();
    $menu = $agent->state;
    $this->settings->set('general.site_title', 'Changed by hand');

    expect($menu['pending'])->name->toBe('update_menu')->followup->toBe(1);

    $replay = new Agent($identity, $this->admin);
    $replay->approve();

    expect($this->settings->get('general.site_title'))->toBe('Changed by hand')
        ->and($build->fresh()->changes)->toHaveCount(1)
        ->and(ActivityLog::query()->where('action', 'ai_agent.update_settings')->count())->toBe(1)
        ->and(collect($replay->state['feed'])->pluck('text')->filter()->all())->toContain(__('qalam-ai-assistant::messages.build_stale'))
        ->and(collect($replay->state['feed'])->where('type', 'decision')->count())->toBe(collect($identity['feed'])->where('type', 'decision')->count())
        ->and($replay->state['pending'])->name->toBe('update_menu');

    $again = new Agent($identity, $this->admin);
    $again->reject();

    expect(array_column($build->fresh()->followups, 'status'))->toBe(['applied', 'pending', 'pending'])
        ->and(collect($again->state['feed'])->where('type', 'decision')->count())->toBe(collect($identity['feed'])->where('type', 'decision')->count());

    (new SiteBuilder($this->admin))->undo($build);

    $late = new Agent($menu, $this->admin);
    $late->approve();

    expect(Menu::query()->count())->toBe(0)
        ->and($this->settings->get('reading.front_page'))->not->toBe('page')
        ->and(array_column($build->fresh()->followups, 'status'))->toBe(['applied', 'cancelled', 'cancelled'])
        ->and($late->state['pending'])->toBeNull()
        ->and(ActivityLog::query()->where('action', 'ai_agent.update_menu')->count())->toBe(0);
});

it('starts one build when the same approved plan is sent again', function () {
    qaiBuildFake(qaiBuildTool('p1', 'propose_site_plan', qaiBuildPlan()), qaiBuildText('بدأ.'), qaiBuildText('حاضر.'));
    $this->actingAs($this->admin);

    $agent = new Agent(Agent::fresh(), $this->admin);
    $agent->send('ابنِ لي موقعاً');
    $proposed = $agent->state;
    $agent->approve();

    $replay = new Agent($proposed, $this->admin);
    $replay->approve(['site_title' => 'اسم آخر']);
    $messages = qaiBuildRequests()[2]['messages'];

    expect(SiteBuild::query()->count())->toBe(1)
        ->and(SiteBuild::query()->sole()->plan['site_title'])->toBe('عيادة الابتسامة')
        ->and(end($messages)['content'][0])->is_error->toBeTrue()->content->toContain('already approved')
        ->and($replay->state['build'])->toBeNull()
        ->and(ActivityLog::query()->where('action', 'ai_agent.propose_site_plan')->count())->toBe(1);
});

it('lets one request at a time write a page, on the build as it is now', function () {
    qaiBuildFake(qaiBuildTool('p1', 'propose_site_plan', qaiBuildPlan()), qaiBuildText('بدأ.'), qaiBuildPage('الرئيسية'), qaiBuildPage('خدماتنا'), qaiBuildPage('تواصل معنا'));
    $this->actingAs($this->admin);

    $agent = qaiBuildStart($this->admin, qaiBuildPlan());
    $stale = SiteBuild::query()->sole();
    $lock = \Illuminate\Support\Facades\Cache::lock('qalam-ai-site-build:'.$stale->id, 60);

    expect($lock->get())->toBeTrue();

    $agent->advance();
    $agent->resume();
    $agent->finish();

    expect(qaiBuildRequests())->toHaveCount(2)
        ->and(Post::query()->count())->toBe(0)
        ->and($stale->fresh()->status)->toBe(SiteBuild::BUILDING)
        ->and(fn () => (new SiteBuilder($this->admin))->undo($stale))->toThrow(ToolError::class, 'still writing');

    $lock->release();
    $agent->advance();
    $builder = new SiteBuilder($this->admin);
    $builder->step($stale);
    $builder->step(SiteBuild::query()->sole()->setAttribute('pages', $stale->getOriginal('pages')));

    expect(Post::query()->orderBy('id')->pluck('title')->all())->toBe(['الرئيسية', 'خدماتنا', 'تواصل معنا'])
        ->and(qaiBuildRequests())->toHaveCount(5)
        ->and(SiteBuild::query()->sole()->postIds())->toBe(Post::query()->orderBy('id')->pluck('id')->all());
});

it('leaves a draft alone on undo when its image, indexing, order, parent, code or categories changed', function () {
    Storage::disk('uploads')->put('2026/12/a.jpg', 'image');
    $image = Media::query()->create(['disk' => 'uploads', 'path' => '2026/12/a.jpg', 'filename' => 'a.jpg', 'original_name' => 'a.jpg', 'mime' => 'image/jpeg', 'size' => 5]);
    $category = \App\Models\Category::query()->create(['name' => 'Clinic', 'slug' => 'clinic']);
    $plan = qaiBuildPlan(['pages' => array_map(fn (int $i) => ['key' => 'page-'.$i, 'title' => 'صفحة '.$i, 'sections' => ['cta']], range(1, 8)), 'menu' => [], 'home' => null, 'colors' => [], 'site_title' => '', 'tagline' => '']);
    qaiBuildFake(qaiBuildTool('p1', 'propose_site_plan', $plan), qaiBuildText('بدأ.'), ...array_map(fn (int $i) => qaiBuildPage('صفحة '.$i, ['ar'], [['type' => 'cta', 'heading' => 'أهلاً '.$i]]), range(1, 8)));
    $this->actingAs($this->admin);

    $agent = qaiBuildStart($this->admin, $plan);
    $build = qaiBuildRun($agent, 8);
    $posts = Post::query()->orderBy('id')->get();

    expect($posts)->toHaveCount(8)->and($build->status)->toBe(SiteBuild::DONE);

    $posts[0]->update(['featured_media_id' => $image->id]);
    $posts[1]->update(['og_image_id' => $image->id]);
    $posts[2]->update(['noindex' => true]);
    $posts[3]->update(['custom_code' => ['css' => 'body{color:red}']]);
    $posts[4]->update(['parent_id' => $posts[7]->id]);
    $posts[5]->update(['menu_order' => 99]);
    $posts[6]->categories()->attach($category->id);

    $result = (new SiteBuilder($this->admin))->undo($build);

    expect($result['trashed'])->toBe(1)
        ->and($result['skipped'])->toBe($posts->take(7)->pluck('title')->all())
        ->and(Post::query()->count())->toBe(7)
        ->and(Post::onlyTrashed()->pluck('id')->all())->toBe([$posts[7]->id]);
});

it('keeps no draft the build does not know when saving the build fails', function () {
    expect(app(PluginManager::class)->activate('qalam-sections'))->toBe([]);
    qaiBuildFake(qaiBuildTool('p1', 'propose_site_plan', qaiBuildPlan()), qaiBuildText('بدأ.'), qaiBuildPage('الرئيسية'), qaiBuildPage('الرئيسية'));
    $this->actingAs($this->admin);

    $agent = qaiBuildStart($this->admin, qaiBuildPlan());
    $fail = true;
    SiteBuild::updating(function (SiteBuild $build) use (&$fail) {
        if ($fail && collect((array) $build->pages)->contains('status', SiteBuild::PAGE_DONE)) {
            throw new LogicException('disk-full-7712');
        }
    });

    try {
        $build = qaiBuildRun($agent, 1);

        expect($build->status)->toBe(SiteBuild::PAUSED)
            ->and($build->pages[0])->status->toBe('failed')->posts->toBe([])
            ->and($build->pages[0]['error'])->toBe(__('qalam-ai-assistant::messages.failed'))
            ->and($build->tokens)->toBe(1500)
            ->and(Post::withTrashed()->count())->toBe(0)
            ->and(\QalamSections\Faq\Faq::query()->count())->toBe(0)
            ->and(ActivityLog::query()->where('action', 'ai_agent.build_page')->count())->toBe(0);

        $fail = false;
        $agent->resume();
        $build = qaiBuildRun($agent, 1);

        expect($build->postIds())->toBe([Post::query()->sole()->id])
            ->and($build->tokens)->toBe(3000);
    } finally {
        SiteBuild::flushEventListeners();
    }
});

it('links to the address a page really got when its planned address was taken', function () {
    expect(app(PluginManager::class)->activate('qalam-sections'))->toBe([]);
    qaiBuildFake(qaiBuildTool('p1', 'propose_site_plan', qaiBuildPlan()), qaiBuildText('بدأ.'), qaiBuildPage('الرئيسية'), qaiBuildPage('خدماتنا'), qaiBuildPage('تواصل معنا'));
    $this->actingAs($this->admin);

    $agent = qaiBuildStart($this->admin, qaiBuildPlan());
    Post::factory()->page()->create(['title' => 'Someone else', 'slug' => 'services']);
    $build = qaiBuildRun($agent, 3);
    $services = Post::query()->where('title', 'خدماتنا')->sole();
    $contact = Post::query()->where('title', 'تواصل معنا')->sole();

    expect($services->slug)->toBe('services-2')
        ->and($build->pages[1]['posts']['ar']['slug'])->toBe('services-2')
        ->and($contact->content['content'][0]['attrs']['config']['secondary_url'])->toBe('/services-2')
        ->and($contact->content['content'][0]['attrs']['config']['primary_url'])->toBe('/contact')
        ->and(implode("\n", $build->pages[1]['todo']))->toContain('services-2');
});

it('does not go on by itself with a build left alone, hides old builds and keeps room in the token budget for the next page', function () {
    qaiBuildFake(qaiBuildTool('p1', 'propose_site_plan', qaiBuildPlan(['colors' => [], 'site_title' => '', 'tagline' => ''])), qaiBuildText('بدأ.'), qaiBuildPage('الرئيسية'));
    $this->actingAs($this->admin);

    $agent = qaiBuildStart($this->admin, qaiBuildPlan());
    $build = SiteBuild::query()->sole();
    SiteBuild::query()->whereKey($build->id)->update(['updated_at' => now()->subMinutes(SiteBuilder::AUTO_CONTINUE_MINUTES + 1)]);

    $page = Livewire::test(AgentPage::class)->call('buildStep');

    expect($build->fresh()->status)->toBe(SiteBuild::PAUSED)
        ->and(qaiBuildRequests())->toHaveCount(2)
        ->and(Post::query()->count())->toBe(0);

    $page->assertSee(__('qalam-ai-assistant::messages.build_resume'))->call('resumeBuild')->call('buildStep');

    expect($build->fresh()->status)->toBe(SiteBuild::BUILDING)
        ->and(Post::query()->count())->toBe(1);

    SiteBuild::query()->whereKey($build->id)->update(['tokens' => SiteBuilder::MAX_TOKENS - SiteBuilder::PAGE_RESERVE + 1]);
    $page->call('buildStep');

    expect($build->fresh()->status)->toBe(SiteBuild::DONE)
        ->and($build->fresh()->result['note'])->toContain(number_format(SiteBuilder::MAX_TOKENS))
        ->and(qaiBuildRequests())->toHaveCount(3)
        ->and(Post::query()->count())->toBe(1);

    foreach ([SiteBuild::BUILDING, SiteBuild::PAUSED, SiteBuild::DONE] as $status) {
        SiteBuild::query()->whereKey($build->id)->update(['status' => $status, 'updated_at' => now()->subDays(SiteBuilder::KEEP_DAYS)->subMinute()]);
        expect(SiteBuilder::current($this->admin))->toBeNull();
    }

    Livewire::test(AgentPage::class)->assertDontSee(__('qalam-ai-assistant::messages.build_heading'));
});
