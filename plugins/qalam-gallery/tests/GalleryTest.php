<?php

use App\Models\Post;
use App\Plugins\PluginManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use QalamGallery\Blocks\VideoBlock;
use QalamGallery\Models\Gallery;
use Tests\TestCase;

pest()->extend(TestCase::class)->use(RefreshDatabase::class);

beforeEach(function () {
    expect(app(PluginManager::class)->activate('qalam-gallery'))->toBe([]);
});

function galleryPost(array $blocks)
{
    return Post::factory()->published()->create([
        'content' => ['type' => 'doc', 'content' => array_map(fn ($b) => ['type' => 'customBlock', 'attrs' => $b], $blocks)],
    ]);
}

it('renders galleries as a grid with a lightbox or as a slider', function () {
    $gallery = Gallery::query()->create(['name' => 'مشروع الرياض', 'images' => ['gallery/a.jpg', 'gallery/b.jpg'], 'captions' => ['gallery/a.jpg' => 'الواجهة']]);

    $post = galleryPost([
        ['id' => 'qalam-gallery', 'config' => ['gallery' => $gallery->id, 'layout' => 'grid', 'columns' => 4]],
        ['id' => 'qalam-gallery', 'config' => ['gallery' => $gallery->id, 'layout' => 'slider']],
    ]);

    $html = $this->get('/blog/'.$post->slug)->assertOk()->getContent();

    expect($html)->toContain('repeat(4,minmax(0,1fr))')
        ->toContain('data-qalam-lightbox="g'.$gallery->id.'"')
        ->toContain('data-caption="الواجهة"')
        ->toContain('window.qalamLightbox')
        ->toContain('class="qalam-slider"')
        ->toContain('/uploads/gallery/b.jpg');
});

it('parses video links', function () {
    expect(VideoBlock::parse('https://www.youtube.com/watch?v=dQw4w9WgXcQ&t=10'))->toBe(['type' => 'youtube', 'id' => 'dQw4w9WgXcQ'])
        ->and(VideoBlock::parse('https://youtu.be/dQw4w9WgXcQ'))->toBe(['type' => 'youtube', 'id' => 'dQw4w9WgXcQ'])
        ->and(VideoBlock::parse('https://youtube.com/shorts/dQw4w9WgXcQ'))->toBe(['type' => 'youtube', 'id' => 'dQw4w9WgXcQ'])
        ->and(VideoBlock::parse('https://vimeo.com/123456789'))->toBe(['type' => 'vimeo', 'id' => '123456789'])
        ->and(VideoBlock::parse('https://cdn.example.com/a.mp4'))->toBe(['type' => 'file', 'id' => 'https://cdn.example.com/a.mp4'])
        ->and(VideoBlock::parse('javascript:alert(1)'))->toBeNull();
});

it('renders privacy-friendly YouTube and before/after blocks', function () {
    $post = galleryPost([
        ['id' => 'qalam-gallery-video', 'config' => ['url' => 'https://youtu.be/dQw4w9WgXcQ', 'title' => 'جولة']],
        ['id' => 'qalam-gallery-before-after', 'config' => ['before' => 'gallery/old.jpg', 'after' => 'gallery/new.jpg', 'before_label' => 'قبل', 'after_label' => 'بعد']],
    ]);

    expect($post->content_html)->toContain('data-yt="dQw4w9WgXcQ"')
        ->toContain('i.ytimg.com/vi/dQw4w9WgXcQ/hqdefault.jpg')
        ->not->toContain('<iframe src="https://www.youtube')
        ->toContain('class="qalam-before-after"')
        ->toContain('/uploads/gallery/old.jpg');
});

it('reduces grid columns on tablets and phones', function () {
    $gallery = Gallery::query()->create(['name' => 'صور', 'images' => ['gallery/a.jpg', 'gallery/b.jpg']]);
    $post = galleryPost([['id' => 'qalam-gallery', 'config' => ['gallery' => $gallery->id, 'layout' => 'grid', 'columns' => 6]]]);

    $html = $this->get('/blog/'.$post->slug)->assertOk()->getContent();

    expect($html)->toContain('class="qalam-gallery-grid qg-c6"')
        ->toContain('@media (max-width:768px){.qalam-gallery-grid.qg-c4,.qalam-gallery-grid.qg-c5,.qalam-gallery-grid.qg-c6{grid-template-columns:repeat(3,minmax(0,1fr))!important}}')
        ->toContain('@media (max-width:480px){.qalam-gallery-grid{grid-template-columns:repeat(2,minmax(0,1fr))!important}}');
});

it('keeps scripts out of saved content and adds them with the visitor nonce when the page is shown', function () {
    $gallery = Gallery::query()->create(['name' => 'صور', 'images' => ['gallery/a.jpg']]);
    $post = galleryPost([
        ['id' => 'qalam-gallery-video', 'config' => ['url' => 'https://youtu.be/dQw4w9WgXcQ', 'title' => 'جولة "المعرض"']],
        ['id' => 'qalam-gallery-before-after', 'config' => ['before' => 'gallery/old.jpg', 'after' => 'gallery/new.jpg']],
        ['id' => 'qalam-gallery', 'config' => ['gallery' => $gallery->id, 'layout' => 'grid', 'columns' => 3]],
    ]);

    expect($post->content_html)->not->toContain('<script')->not->toContain('onclick')->not->toContain('nonce=')
        ->toContain('data-yt="dQw4w9WgXcQ"')->toContain('data-title="جولة &quot;المعرض&quot;"');

    $html = $this->get('/blog/'.$post->slug)->assertOk()->getContent();
    $nonce = \App\Core\Security\Csp::nonce();

    expect($html)->toContain('<script nonce="'.$nonce.'">(function(){if(window.qalamBeforeAfter)')
        ->toContain('<script nonce="'.$nonce.'">(function(){if(window.qalamYouTube)')
        ->toContain('e.key!=="Enter"&&e.key!==" "')
        ->toContain('.qalam-gallery-grid a:hover img')
        ->not->toContain('onmouseover')->not->toContain('onclick');
});

it('clears the page cache when galleries change', function () {
    $flushes = 0;
    \App\Plugins\Hooks::action('cache.site.flushed', function () use (&$flushes) {
        $flushes++;
    });

    $item = Gallery::query()->create(['name' => 'صور', 'images' => ['gallery/a.jpg']]);
    $item->update(['name' => 'صور جديدة']);
    $item->delete();

    expect($flushes)->toBe(3);
});
