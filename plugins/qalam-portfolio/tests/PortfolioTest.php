<?php

use App\Models\Post;
use App\Plugins\PluginManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use QalamPortfolio\Models\Project;
use Tests\TestCase;

pest()->extend(TestCase::class)->use(RefreshDatabase::class);

beforeEach(function () {
    expect(app(PluginManager::class)->activate('qalam-portfolio'))->toBe([]);
});

it('lists projects with category filters inside the theme', function () {
    Project::query()->create(['title' => 'هوية مقهى الريشة', 'category' => 'هويات', 'client' => 'الريشة', 'year' => '2026', 'cover' => 'portfolio/a.jpg']);
    Project::query()->create(['title' => 'متجر الورد', 'category' => 'مواقع']);
    Project::query()->create(['title' => 'مسودة', 'is_published' => false]);

    $this->get('/portfolio')
        ->assertOk()
        ->assertSee('أعمالنا')
        ->assertSee('data-filter="هويات"', false)
        ->assertSee('هويات · الريشة · 2026')
        ->assertSee('/uploads/portfolio/a.jpg', false)
        ->assertSee('q-header', false)
        ->assertDontSee('مسودة');
});

it('shows a project page and 404s unpublished ones', function () {
    $project = Project::query()->create(['title' => 'هوية مقهى الريشة', 'body' => "سطر\n<b>آمن</b>", 'link' => 'https://example.com', 'images' => ['portfolio/1.jpg']]);
    $hidden = Project::query()->create(['title' => 'سري', 'is_published' => false]);

    $this->get('/portfolio/'.$project->slug)
        ->assertOk()
        ->assertSee('سطر<br />', false)
        ->assertSee('&lt;b&gt;آمن&lt;/b&gt;', false)
        ->assertSee('href="https://example.com"', false)
        ->assertSee('/uploads/portfolio/1.jpg', false);

    $this->get('/portfolio/'.$hidden->slug)->assertNotFound();
});

it('embeds the latest projects and adds them to the sitemap', function () {
    $project = Project::query()->create(['title' => 'متجر الورد', 'category' => 'مواقع']);
    $post = Post::factory()->published()->create([
        'content' => ['type' => 'doc', 'content' => [['type' => 'customBlock', 'attrs' => ['id' => 'qalam-portfolio-projects', 'config' => ['limit' => 3, 'category' => 'مواقع']]]]],
    ]);

    $this->get('/blog/'.$post->slug)->assertOk()->assertSee('متجر الورد')->assertSee(url('/portfolio'), false);
    $this->get('/sitemap.xml')->assertOk()->assertSee('/portfolio/'.$project->slug, false);
});

it('lists only projects in the current language, falling back when there are none', function () {
    Project::query()->create(['title' => 'مشروع عربي', 'locale' => 'ar', 'category' => 'هويات']);
    Project::query()->create(['title' => 'English project', 'locale' => 'en', 'category' => 'Brands']);

    app()->setLocale('ar');
    $cards = app(PluginManager::class)->instance('qalam-portfolio')->cards(6, '');
    expect($cards)->toContain('مشروع عربي')->not->toContain('English project')
        ->and(Project::categories())->toBe(['هويات']);

    app()->setLocale('en');
    expect(app(PluginManager::class)->instance('qalam-portfolio')->cards(6, ''))->toContain('English project')->not->toContain('مشروع عربي');

    Project::query()->where('locale', 'en')->delete();
    expect(app(PluginManager::class)->instance('qalam-portfolio')->cards(6, ''))->toContain('مشروع عربي');

    $this->get('/portfolio')->assertOk()->assertSee('مشروع عربي');
});

it('only marks gallery images for a lightbox when one is loaded', function () {
    $project = Project::query()->create(['title' => 'معرض', 'images' => ['portfolio/1.jpg']]);

    $this->get('/portfolio/'.$project->slug)->assertOk()->assertDontSee('data-qalam-lightbox', false);

    expect(app(PluginManager::class)->activate('qalam-gallery'))->toBe([]);
    $this->get('/portfolio/'.$project->slug)->assertOk()
        ->assertSee('data-qalam-lightbox="project"', false)
        ->assertSee('window.qalamLightbox', false);
});

it('serves the portfolio without starting a visitor session, so the page cache keeps working', function () {
    Project::query()->create(['title' => 'هوية مقهى الريشة']);

    $this->get('/portfolio')->assertOk()->assertCookieMissing(config('session.cookie'))->assertCookieMissing('XSRF-TOKEN');
});

it('sends the old address of a project to its new one when its slug changes', function () {
    expect(app(PluginManager::class)->activate('qalam-seo'))->toBe([]);
    $project = Project::query()->create(['title' => 'هوية مقهى']);
    $old = '/portfolio/'.rawurlencode($project->slug);

    $project->update(['slug' => 'cafe-identity']);
    $this->get($old)->assertStatus(301)->assertHeader('Location', url('/portfolio/cafe-identity'));

    $project->delete();
    expect(\QalamSeo\Models\Redirect::query()->count())->toBe(0);
});

it('serves the portfolio in every language of a multilingual site', function () {
    app(App\Core\Settings\Settings::class)->set('general.default_locale', 'ar');
    app(App\Core\Settings\Settings::class)->set('languages.enabled', ['ar', 'en']);
    $ar = Project::query()->create(['title' => 'مشروع عربي', 'locale' => 'ar']);
    $en = Project::query()->create(['title' => 'English project', 'locale' => 'en']);

    $this->get('/en/portfolio')->assertOk()->assertSee('English project')->assertDontSee('مشروع عربي')
        ->assertSee('href="'.url('/en/portfolio/'.$en->slug).'"', false)
        ->assertSee('<link rel="canonical" href="'.url('/en/portfolio').'"', false);
    $this->get('/portfolio')->assertOk()->assertSee('مشروع عربي')->assertDontSee('English project')
        ->assertSee('href="'.url('/portfolio/'.$ar->slug).'"', false);

    $this->get('/en/portfolio/'.$en->slug)->assertOk()->assertSee('English project')->assertSee('href="'.url('/en/portfolio').'"', false);
    expect(app()->getLocale())->toBe('en');
    $this->get('/sitemap.xml')->assertOk()->assertSee(url('/en/portfolio/'.$en->slug), false)->assertSee(url('/portfolio/'.$ar->slug), false);
});
