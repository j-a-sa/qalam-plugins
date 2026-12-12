<?php

use App\Models\Post;
use App\Plugins\PluginManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use QalamAds\Models\Ad;
use Tests\TestCase;

pest()->extend(TestCase::class)->use(RefreshDatabase::class);

beforeEach(function () {
    expect(app(PluginManager::class)->activate('qalam-ads'))->toBe([]);
});

it('places live ads in their zones for client-side rotation', function () {
    $top = Ad::query()->create(['name' => 'رعاية', 'zone' => 'top', 'image' => 'ads/a.jpg', 'link' => 'https://sponsor.example', 'weight' => 3]);
    Ad::query()->create(['name' => 'قديم', 'zone' => 'top', 'image' => 'ads/old.jpg', 'ends_at' => now()->subDay()]);
    Ad::query()->create(['name' => 'موقوف', 'zone' => 'footer', 'image' => 'ads/off.jpg', 'is_active' => false]);
    Ad::query()->create(['name' => 'داخل', 'zone' => 'in_content', 'type' => 'html', 'html' => '<b>sponsored</b>']);

    $post = Post::factory()->published()->create(['content' => ['type' => 'doc', 'content' => collect(range(1, 5))->map(fn ($i) => ['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => 'فقرة '.$i]]])->all()]]);

    $html = $this->get('/blog/'.$post->slug)->assertOk()->getContent();

    expect($html)->toContain('qalam-ad--top')
        ->toContain('/qalam-ads/c/'.$top->id)
        ->toContain('&quot;w&quot;:3')
        ->not->toContain('ads/old.jpg')
        ->not->toContain('qalam-ad--footer')
        ->toContain('qalam-ads\/i');
    expect(strpos($html, 'qalam-ad--in_content'))->toBeGreaterThan(strpos($html, 'فقرة 3'))
        ->and(strpos($html, 'qalam-ad--in_content'))->toBeLessThan(strpos($html, 'فقرة 4'));
});

it('counts clicks and impressions', function () {
    $ad = Ad::query()->create(['name' => 'رعاية', 'zone' => 'top', 'image' => 'ads/a.jpg', 'link' => 'https://sponsor.example/landing']);

    $this->get('/qalam-ads/c/'.$ad->id)->assertRedirect('https://sponsor.example/landing');
    $this->get('/qalam-ads/c/'.$ad->id);
    $this->postJson('/qalam-ads/i', ['ids' => [$ad->id, $ad->id, 999]])->assertOk();

    expect($ad->fresh())->clicks->toBe(2)->impressions->toBe(1)
        ->and($ad->fresh()->ctr())->toBe('200.00%');

    $ad->update(['is_active' => false]);
    $this->get('/qalam-ads/c/'.$ad->id)->assertRedirect(url('/'));
});

it('embeds a chosen ad through the editor block', function () {
    $ad = Ad::query()->create(['name' => 'بلوك', 'zone' => 'block', 'image' => 'ads/b.jpg', 'link' => 'https://b.example']);
    $post = Post::factory()->published()->create([
        'content' => ['type' => 'doc', 'content' => [['type' => 'customBlock', 'attrs' => ['id' => 'qalam-ads', 'config' => ['slot' => 'ad:'.$ad->id]]]]],
    ]);

    $this->get('/blog/'.$post->slug)->assertOk()->assertSee('qalam-ad--single', false)->assertSee('/qalam-ads/c/'.$ad->id, false);
});

it('holds HTML ads until marketing consent when a consent banner is present', function () {
    Ad::query()->create(['name' => 'كود', 'zone' => 'top', 'type' => 'html', 'html' => '<script>window.tracker=1</script>']);
    $html = $this->get('/')->assertOk()->getContent();

    expect($html)->toContain("c.has('marketing')")->toContain("addEventListener('qalam:consent'");

    $node = (new Symfony\Component\Process\ExecutableFinder)->find('node');

    if (! $node) {
        $this->markTestSkipped('node is not available');
    }

    preg_match('~<script[^>]*>\s*\(function \(\) \{\s*var beacon.*?</script>~s', $html, $m);
    $runtime = preg_replace('~</?script[^>]*>~', '', $m[0]);
    $slot = json_encode([['id' => 1, 'type' => 'html', 'html' => '<b>ad</b>']]);

    $run = function (string $consent) use ($node, $runtime, $slot) {
        $js = 'var listeners={},slot={a:{"data-qalam-ad":'.json_encode($slot).'},kids:[],getAttribute:function(k){return this.a[k]||null},setAttribute:function(k,v){this.a[k]=v},appendChild:function(c){this.kids.push(c)}};'
            .'var document={readyState:"complete",querySelectorAll:function(){return [slot]},createElement:function(){return {querySelectorAll:function(){return []},appendChild:function(){}}},addEventListener:function(t,f){listeners[t]=f}};'
            .'var navigator={},window={};'.$consent.$runtime
            .'var before=slot.kids.length;window.qalamConsent={has:function(){return true}};listeners["qalam:consent"]&&listeners["qalam:consent"]();'
            .'process.stdout.write(before+","+slot.kids.length);';
        $file = tempnam(sys_get_temp_dir(), 'qad').'.js';
        file_put_contents($file, $js);
        $p = new Symfony\Component\Process\Process([$node, $file]);
        $p->run();
        @unlink($file);

        return trim($p->getOutput()).trim($p->getErrorOutput());
    };

    // No banner: renders straight away. Banner without consent: waits, then renders on qalam:consent.
    expect($run(''))->toBe('1,1')
        ->and($run('window.qalamConsent={has:function(){return false}};'))->toBe('0,1');
});
