<?php

use App\Models\Post;
use App\Models\User;
use App\Plugins\PluginManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use QalamAds\Adsense\Config;
use QalamAds\Adsense\Filament\AdsensePage;
use Tests\TestCase;

pest()->extend(TestCase::class)->use(RefreshDatabase::class);

beforeEach(function () {
    expect(app(PluginManager::class)->activate('qalam-ads'))->toBe([]);
});

it('adds the AdSense script, units and in-article ads', function () {
    Config::save([
        'publisher' => 'pub-1234567890123456',
        'units' => [['name' => 'Article', 'key' => 'article', 'slot' => '1111111111', 'format' => 'in-article'], ['name' => 'Top', 'key' => 'top', 'slot' => '2222222222', 'format' => 'auto']],
        'zones' => ['top' => 'top', 'in_content' => 'article'],
        'in_content_after' => 2,
    ]);
    $post = Post::factory()->published()->create(['content' => ['type' => 'doc', 'content' => collect(range(1, 4))->map(fn ($i) => ['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => 'فقرة '.$i]]])->all()]]);

    $html = $this->get('/blog/'.$post->slug)->assertOk()->getContent();

    expect($html)->toContain('adsbygoogle.js?client=ca-pub-1234567890123456')
        ->toContain('<meta name="google-adsense-account" content="ca-pub-1234567890123456">')
        ->toContain('data-ad-slot="2222222222"')
        ->toContain('data-ad-layout="in-article"');
    expect(strpos($html, 'data-ad-slot="1111111111"'))->toBeGreaterThan(strpos($html, 'فقرة 2'))->toBeLessThan(strpos($html, 'فقرة 3'));
});

it('respects excluded paths and cookie consent', function () {
    Config::save(['publisher' => 'pub-1234567890123456', 'exclude' => "/blog/*\n"]);
    $post = Post::factory()->published()->create();

    $this->get('/blog/'.$post->slug)->assertDontSee('adsbygoogle.js', false);
    $this->get('/')->assertSee('adsbygoogle.js', false);

    expect(app(PluginManager::class)->activate('qalam-cookie-consent'))->toBe([]);
    $this->get('/')->assertSee('type="text/plain" data-qalam-consent="marketing" async src="https://pagead2.googlesyndication.com', false);
});

it('serves ads.txt', function () {
    $this->get('/ads.txt')->assertNotFound();

    Config::save(['publisher' => 'ca-pub-1234567890123456', 'ads_txt_extra' => "example.com, 123, RESELLER\n"]);
    $this->get('/ads.txt')->assertOk()
        ->assertHeader('Content-Type', 'text/plain; charset=UTF-8')
        ->assertSee("google.com, pub-1234567890123456, DIRECT, f08c47fec0942fa0\nexample.com, 123, RESELLER", false);
});

it('saves units from the settings page', function () {
    $this->actingAs(User::factory()->role('admin')->create());

    Livewire::test(AdsensePage::class)
        ->fillForm(['publisher' => 'CA-PUB-1234567890123456', 'units' => [['name' => 'Sidebar Box', 'slot' => '3333333333', 'format' => 'rectangle']]])
        ->call('save')
        ->assertHasNoFormErrors();

    expect(Config::publisher())->toBe('pub-1234567890123456')
        ->and(Config::unit('sidebar-box'))->toMatchArray(['slot' => '3333333333', 'format' => 'rectangle']);
});

it('loads the gated script itself once marketing consent exists', function () {
    Config::save(['publisher' => 'pub-1234567890123456']);
    expect(app(PluginManager::class)->activate('qalam-cookie-consent'))->toBe([]);

    $html = $this->get('/')->assertOk()->getContent();

    expect($html)->toContain('id="qalam-adsense-js"')
        ->toContain('document.addEventListener("qalam:consent",go)')
        ->toContain('c.has("marketing")')
        ->toContain('s.all===true');
});

/** Runs the consent loader in node against a stubbed DOM; true when it loaded AdSense. */
function qaAdsenseLoads(string $loader, string $consentJs): ?bool
{
    $node = (new Symfony\Component\Process\ExecutableFinder)->find('node');

    if (! $node) {
        return null;
    }

    $js = preg_replace('~</?script[^>]*>~', '', $loader);
    $script = 'var loaded=false,o={type:"text/plain",getAttribute:function(){return "https://ads.example/x.js"},parentNode:{replaceChild:function(){loaded=true}}};'
        .'var window={},document={readyState:"complete",addEventListener:function(){},getElementById:function(){return o},createElement:function(){return {}}};'
        .'window.qalamConsent='.$consentJs.';'.$js.'process.stdout.write(String(loaded));';
    $file = tempnam(sys_get_temp_dir(), 'qas').'.js';
    file_put_contents($file, $script);
    $process = new Symfony\Component\Process\Process([$node, $file]);
    $process->run();
    @unlink($file);
    $out = trim($process->getOutput());

    if (! in_array($out, ['true', 'false'], true)) {
        throw new RuntimeException('node failed: '.$process->getErrorOutput().$out);
    }

    return $out === 'true';
}

it('gates AdSense strictly on has("marketing") when the consent API offers it', function () {
    $loader = QalamAds\Adsense\Integration::consentLoader(true);

    if (qaAdsenseLoads($loader, 'undefined') === null) {
        $this->markTestSkipped('node is not available');
    }

    $has = fn (bool $answer, string $state) => '{state:'.$state.',has:function(k){return '.($answer ? 'true' : 'false').'}}';

    expect(qaAdsenseLoads($loader, $has(true, '{marketing:true}')))->toBeTrue()
        // has() says no: other accepted categories must not load ads.
        ->and(qaAdsenseLoads($loader, $has(false, '{necessary:true,analytics:true}')))->toBeFalse()
        ->and(qaAdsenseLoads($loader, $has(false, '{necessary:true,all:true}')))->toBeFalse()
        ->and(qaAdsenseLoads(QalamAds\Adsense\Integration::consentLoader(false), $has(false, '{necessary:true,analytics:true}')))->toBeFalse()
        // No consent API at all, or no state yet.
        ->and(qaAdsenseLoads($loader, 'undefined'))->toBeFalse()
        ->and(qaAdsenseLoads($loader, '{state:null}'))->toBeFalse()
        // Older consent plugin without has(): explicit grants work...
        ->and(qaAdsenseLoads($loader, '{state:{marketing:true}}'))->toBeTrue()
        ->and(qaAdsenseLoads($loader, '{state:{all:true}}'))->toBeTrue()
        // ...an implicit one only when Marketing is not an offered category.
        ->and(qaAdsenseLoads($loader, '{state:{necessary:true,analytics:true}}'))->toBeFalse()
        ->and(qaAdsenseLoads(QalamAds\Adsense\Integration::consentLoader(false), '{state:{necessary:true,analytics:true}}'))->toBeTrue()
        ->and(qaAdsenseLoads(QalamAds\Adsense\Integration::consentLoader(false), '{state:{necessary:true,analytics:true},offered:["analytics","marketing"]}'))->toBeFalse()
        ->and(qaAdsenseLoads(QalamAds\Adsense\Integration::consentLoader(false), '{state:{necessary:true,marketing:false,analytics:true}}'))->toBeFalse();
});

it('tells the loader whether the banner offers Marketing', function () {
    expect(QalamAds\Adsense\Integration::marketingOffered())->toBeTrue();
    app(\App\Core\Settings\Settings::class)->set('plugin.qalam-cookie-consent', ['marketing' => false]);
    expect(QalamAds\Adsense\Integration::marketingOffered())->toBeFalse()
        ->and(QalamAds\Adsense\Integration::consentLoader())->toContain('var mo=false');
});
