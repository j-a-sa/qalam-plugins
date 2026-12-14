<?php

use App\Core\Settings\Settings;
use App\Models\Post;
use App\Models\User;
use App\Plugins\PluginManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use QalamPodcast\Filament\Resources\Episodes\Pages\CreateEpisode;
use QalamPodcast\Models\Episode;
use Tests\TestCase;

pest()->extend(TestCase::class)->use(RefreshDatabase::class);

beforeEach(function () {
    Storage::fake('uploads');
    expect(app(PluginManager::class)->activate('qalam-podcast'))->toBe([]);
    app(Settings::class)->set('plugin.qalam-podcast', [
        'title' => 'بودكاست المال & الأعمال', 'description' => 'حوارات أسبوعية عن ريادة الأعمال.', 'author' => 'سارة العتيبي',
        'owner_email' => 'podcast@site.sa', 'cover' => 'https://cdn.site.sa/cover.jpg', 'category' => 'Business', 'language' => 'ar',
    ]);
    Storage::disk('uploads')->put('podcast/ep1.mp3', str_repeat('a', 2048));
    $this->first = Episode::query()->create(['title' => 'الحلقة الأولى: البداية <مهمة>', 'summary' => 'كيف تبدأ مشروعك', 'notes' => "## المحاور\n\n- الفكرة\n- التمويل\n\n<script>alert(1)</script>", 'audio_path' => 'podcast/ep1.mp3', 'duration' => 2535, 'season' => 1, 'number' => 1, 'published_at' => now()->subDays(7)]);
    $this->second = Episode::query()->create(['title' => 'الحلقة الثانية', 'audio_url' => 'https://media.site.sa/ep2.m4a?x=1', 'audio_bytes' => 5000, 'duration' => 3930, 'season' => 1, 'number' => 2, 'episode_type' => 'bonus', 'published_at' => now()->subDay()]);
    $this->future = Episode::query()->create(['title' => 'حلقة قادمة', 'audio_url' => 'https://media.site.sa/ep3.mp3', 'published_at' => now()->addDays(3)]);
    $this->hidden = Episode::query()->create(['title' => 'مسودة', 'audio_url' => 'https://media.site.sa/ep4.mp3', 'is_published' => false]);
});

it('lists published episodes with players and shows each episode with notes and structured data', function () {
    $this->get('/podcast')->assertOk()
        ->assertSee('بودكاست المال &amp; الأعمال', false)
        ->assertSee('الحلقة الثانية')->assertSee('الحلقة الأولى: البداية &lt;مهمة&gt;', false)
        ->assertDontSee('حلقة قادمة')->assertDontSee('مسودة')
        ->assertSee('1:05:30')->assertSee('42:15')->assertSee('حلقة إضافية')
        ->assertSee('<link rel="alternate" type="application/rss+xml"', false)
        ->assertSeeInOrder(['الحلقة الثانية', 'الحلقة الأولى']);

    $this->get($this->first->url())->assertOk()
        ->assertSee('<audio controls preload="none"', false)->assertSee('/podcast/ep1.mp3', false)
        ->assertSee('<h2>المحاور</h2>', false)->assertDontSee('<script>alert(1)</script>', false)
        ->assertSee('"@type":"PodcastEpisode"', false)->assertSee('"episodeNumber":1', false)
        ->assertSee('الموسم 1 · الحلقة 1');

    $this->get($this->future->url())->assertNotFound();
    $this->get($this->hidden->url())->assertNotFound();

    $sitemap = \QalamPodcast\Plugin::sitemap();
    expect(collect($sitemap)->pluck('loc')->all())->toContain(url('/podcast'), $this->first->url())->not->toContain($this->future->url());
});

it('builds an RSS feed with the Apple Podcasts tags', function () {
    $response = $this->get('/podcast/feed.xml')->assertOk()->assertHeader('Content-Type', 'application/rss+xml; charset=UTF-8');
    $xml = simplexml_load_string($response->getContent());
    $itunes = 'http://www.itunes.com/dtds/podcast-1.0.dtd';

    expect($xml)->not->toBeFalse();
    $channel = $xml->channel;
    $tags = $channel->children($itunes);

    expect((string) $channel->title)->toBe('بودكاست المال & الأعمال')
        ->and((string) $channel->language)->toBe('ar')
        ->and((string) $tags->author)->toBe('سارة العتيبي')
        ->and((string) $tags->owner->children($itunes)->email)->toBe('podcast@site.sa')
        ->and((string) $tags->image->attributes()['href'])->toBe('https://cdn.site.sa/cover.jpg')
        ->and((string) $tags->category->attributes()['text'])->toBe('Business')
        ->and((string) $tags->explicit)->toBe('false')
        ->and((string) $tags->type)->toBe('episodic')
        ->and(count($channel->item))->toBe(2);

    $latest = $channel->item[0];
    $first = $channel->item[1];
    $firstTags = $first->children($itunes);

    expect((string) $latest->title)->toBe('الحلقة الثانية')
        ->and((string) $latest->enclosure['url'])->toBe('https://media.site.sa/ep2.m4a?x=1')
        ->and((string) $latest->enclosure['type'])->toBe('audio/x-m4a')
        ->and((string) $latest->enclosure['length'])->toBe('5000')
        ->and((string) $latest->children($itunes)->episodeType)->toBe('bonus')
        ->and((string) $first->title)->toBe('الحلقة الأولى: البداية <مهمة>')
        ->and((string) $first->enclosure['length'])->toBe('2048')
        ->and((string) $first->enclosure['type'])->toBe('audio/mpeg')
        ->and((string) $firstTags->duration)->toBe('2535')
        ->and((string) $firstTags->season)->toBe('1')
        ->and((string) $firstTags->episode)->toBe('1')
        ->and((string) $first->guid)->toBe($this->first->guid)
        ->and((string) $first->guid['isPermaLink'])->toBe('false')
        ->and((string) $first->description)->toContain('<h2>المحاور</h2>')->not->toContain('<script>')
        ->and(strtotime((string) $first->pubDate))->toBe($this->first->published_at->getTimestamp());

    $guid = $this->first->guid;
    $this->first->update(['title' => 'عنوان جديد']);
    expect($this->first->fresh()->guid)->toBe($guid);
});

it('plays an episode inside any page through the block', function () {
    $html = '<p>استمع:</p><div class="qalam-podcast-embed" data-qalam-podcast="latest"></div><div data-qalam-podcast="'.$this->first->slug.'"></div><div data-qalam-podcast="missing"></div>';
    $out = app(\QalamPodcast\Plugin::class, ['manifest' => app(PluginManager::class)->manifest('qalam-podcast')])->expand($html);

    expect($out)->toContain('ep2.m4a')->toContain('/podcast/ep1.mp3')->not->toContain('data-qalam-podcast=');

    $page = Post::factory()->published()->page()->create(['title' => 'صفحة البودكاست', 'slug' => 'listen']);
    Post::query()->whereKey($page->id)->update(['content_html' => '<div data-qalam-podcast="latest"></div>']);
    $this->get('/listen')->assertOk()->assertSee('ep2.m4a', false);
});

it('reads episode lengths written in several ways', function (string $input, int $seconds) {
    expect(Episode::seconds($input))->toBe($seconds);
})->with([['2535', 2535], ['42:15', 2535], ['1:05:30', 3930], ['٤٢:١٥', 2535], ['abc', 0], ['', 0]]);

it('lets editors add episodes by upload or by link', function () {
    Http::fake(['media.site.sa/*' => Http::response('', 200, ['Content-Length' => '987654'])]);
    $admin = User::factory()->role('admin')->create();
    $this->actingAs($admin)->get('/admin/qalam-podcast')->assertOk()->assertSee('الحلقة الثانية');
    $this->actingAs($admin)->get('/admin/qalam-podcast/create')->assertOk()->assertSee('الملف الصوتي');

    Livewire::test(CreateEpisode::class)
        ->fillForm(['title' => 'حلقة برابط', 'audio_url' => 'https://media.site.sa/new.mp3', 'duration' => '1:00:05', 'season' => 2, 'number' => 1])
        ->call('create')->assertHasNoFormErrors();
    $linked = Episode::query()->where('title', 'حلقة برابط')->first();
    expect($linked->audio_bytes)->toBe(987654)->and($linked->duration)->toBe(3605)->and($linked->audio_type)->toBe('audio/mpeg')->and($linked->isLive())->toBeTrue();

    Livewire::test(CreateEpisode::class)
        ->fillForm(['title' => 'حلقة مرفوعة', 'audio_path' => UploadedFile::fake()->createWithContent('talk.m4a', str_repeat('b', 4096)), 'duration' => '12:00'])
        ->call('create')->assertHasNoFormErrors();
    $uploaded = Episode::query()->where('title', 'حلقة مرفوعة')->first();
    expect($uploaded->audio_path)->toStartWith('podcast/')->and($uploaded->audio_bytes)->toBe(4096)->and($uploaded->audio_type)->toBe('audio/x-m4a');

    Livewire::test(CreateEpisode::class)->fillForm(['title' => 'بلا صوت', 'duration' => 'abc'])->call('create')->assertHasFormErrors(['audio_path', 'duration']);

    expect($this->actingAs(User::factory()->role('author')->create())->get('/admin/qalam-podcast')->status())->toBeIn([302, 403]);
});

it('serves the podcast pages in English', function () {
    app(Settings::class)->set('general.default_locale', 'ar');
    app(Settings::class)->set('languages.enabled', ['ar', 'en']);
    $this->get('/en/podcast')->assertOk()->assertSee('Subscribe with a podcast app')->assertSee('Season 1 · Episode 2');
    $this->get('/en/podcast/'.$this->first->slug)->assertOk()->assertSee('All episodes of');
    $this->get('/en/podcast/'.$this->future->slug)->assertNotFound();
    $this->get('/sitemap.xml')->assertOk()
        ->assertSee('<loc>'.e(url('/en/podcast')).'</loc>', false)
        ->assertSee('<loc>'.e($this->first->url('en')).'</loc>', false)
        ->assertSee('<xhtml:link rel="alternate" hreflang="en" href="'.e($this->first->url('en')).'"/>', false)
        ->assertSee('<xhtml:link rel="alternate" hreflang="ar" href="'.e(str_replace('/en/', '/', $this->first->url('en'))).'"/>', false);
});

it('saves an episode from the dashboard', function () {
    $this->actingAs(User::factory()->role('admin')->create());

    Livewire::test(\QalamPodcast\Filament\Resources\Episodes\Pages\EditEpisode::class, ['record' => $this->first->getRouteKey()])
        ->assertFormSet(['duration' => '42:15'])
        ->fillForm(['title' => 'الحلقة الأولى: البداية', 'summary' => 'ملخص جديد', 'notes' => "## المحاور\n\n- السوق", 'episode_type' => 'trailer', 'season' => 2, 'number' => 7, 'explicit' => true, 'is_published' => false])
        ->call('save')
        ->assertHasNoFormErrors();

    $episode = $this->first->fresh();
    expect($episode->title)->toBe('الحلقة الأولى: البداية')->and($episode->summary)->toBe('ملخص جديد')->and($episode->notes)->toBe("## المحاور\n\n- السوق")
        ->and($episode->episode_type)->toBe('trailer')->and($episode->season)->toBe(2)->and($episode->number)->toBe(7)
        ->and($episode->explicit)->toBeTrue()->and($episode->is_published)->toBeFalse()
        ->and($episode->duration)->toBe(2535)->and($episode->audio_path)->toBe('podcast/ep1.mp3');

    Livewire::test(\QalamPodcast\Filament\Resources\Episodes\Pages\EditEpisode::class, ['record' => $this->first->getRouteKey()])
        ->fillForm(['duration' => '1:02:03'])->call('save')->assertHasNoFormErrors();
    expect($this->first->fresh()->duration)->toBe(3723);

    Livewire::test(\QalamPodcast\Filament\Resources\Episodes\Pages\EditEpisode::class, ['record' => $this->first->getRouteKey()])
        ->fillForm(['duration' => 'abc'])->call('save')->assertHasFormErrors(['duration']);
});
