<?php

use App\Models\Category;
use App\Models\Media;
use App\Models\Post;
use App\Models\Tag;
use App\Plugins\PluginManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use QalamImport\Importer;
use QalamImport\MediaQueue;
use QalamImport\Models\MediaTask;
use QalamImport\Models\Run;
use QalamImport\Sources\BloggerXml;
use QalamImport\Sources\WordPressApi;
use QalamImport\Sources\Wxr;
use Tests\TestCase;

pest()->extend(TestCase::class)->use(RefreshDatabase::class);

function qiOptions(array $extra = []): array
{
    return array_merge(['locale' => 'ar', 'pages' => true, 'drafts' => false, 'images' => true, 'redirects' => true, 'comments' => true], $extra);
}

function qiPng(): string
{
    $image = imagecreatetruecolor(4, 4);
    ob_start();
    imagepng($image);

    return (string) ob_get_clean();
}

beforeEach(function () {
    Storage::fake('uploads');
    foreach (['qalam-import', 'qalam-seo', 'qalam-comments'] as $slug) {
        expect(app(PluginManager::class)->activate($slug))->toBe([]);
    }

    \QalamImport\SafeUrl::resolveUsing(null);
});

it('imports a WordPress export with terms, comments, redirects and queued images', function () {
    $run = Run::query()->create(['source' => 'wxr']);
    $run = (new Importer($run, qiOptions()))->run(Wxr::items(__DIR__.'/fixtures/wordpress.xml'));

    expect($run->status)->toBe('done')
        ->and($run->counts)->toMatchArray(['posts' => 1, 'pages' => 1, 'skipped' => 1, 'categories' => 1, 'tags' => 1, 'images' => 2, 'redirects' => 1, 'comments' => 1, 'failed' => 0]);

    $post = Post::query()->where('type', 'post')->sole();
    expect($post)->title->toBe('أول مقال & تجربة')->slug->toBe('أول-مقال')->excerpt->toBe('ملخص المقال')
        ->and($post->published_at->utc()->format('Y-m-d H:i'))->toBe('2024-01-15 09:00')
        ->and($post->content_html)->toContain('فقرة أولى')->not->toContain('<script')->not->toContain('[caption')
        ->and($post->categories->pluck('name')->all())->toBe(['تقنية'])
        ->and($post->tags->pluck('name')->all())->toBe(['Laravel']);

    expect(\QalamComments\Models\Comment::query()->where('post_id', $post->id)->sole())->name->toBe('سارة')->status->toBe('approved');
    expect(\QalamSeo\Models\Redirect::query()->pluck('from_path')->all())->toBe(['/2024/01/أول-مقال']);

    $this->get('/2024/01/'.rawurlencode('أول-مقال').'/')->assertRedirect();

    $again = (new Importer(Run::query()->create(['source' => 'wxr']), qiOptions()))->run(Wxr::items(__DIR__.'/fixtures/wordpress.xml'));
    expect($again->counts['posts'])->toBe(0)->and(Post::query()->count())->toBe(2);
});

it('downloads queued images into the media library and rewrites content', function () {
    Http::fake(['old.example.com/*' => Http::response(qiPng(), 200, ['Content-Type' => 'image/png'])]);
    \QalamImport\SafeUrl::resolveUsing(fn () => ['93.184.216.34']);
    (new Importer(Run::query()->create(['source' => 'wxr']), qiOptions()))->run(Wxr::items(__DIR__.'/fixtures/wordpress.xml'));

    expect(MediaQueue::tick(10))->toBe(2)
        ->and(MediaTask::query()->where('status', 'done')->count())->toBe(2)
        ->and(Media::query()->count())->toBe(2);

    $post = Post::query()->where('type', 'post')->sole();
    expect($post->featured_media_id)->not->toBeNull()
        ->and($post->content_html)->not->toContain('old.example.com/wp-content')
        ->and($post->content_html)->toContain('imported/');
});

it('imports Blogger backups with labels and comments', function () {
    $run = (new Importer(Run::query()->create(['source' => 'blogger_xml']), qiOptions(['images' => false])))->run(BloggerXml::items(__DIR__.'/fixtures/blogger.xml'));

    expect($run->counts)->toMatchArray(['posts' => 1, 'skipped' => 1, 'comments' => 1, 'redirects' => 1]);
    $post = Post::query()->sole();
    expect($post->slug)->toBe('alula-trip')
        ->and($post->content_html)->toContain('في العلا')
        ->and(Category::query()->pluck('name')->all())->toBe(['سفر']);
    $this->get('/2023/05/alula-trip.html')->assertRedirect(url('/blog/alula-trip'));
});

it('reads posts from the WordPress REST API', function () {
    \QalamImport\SafeUrl::resolveUsing(fn () => ['93.184.216.34']);
    Http::fake([
        'wp.example.com/wp-json/wp/v2/posts*' => Http::response([[
            'id' => 7, 'slug' => 'hello', 'link' => 'https://wp.example.com/hello/', 'date_gmt' => '2024-02-01T10:00:00',
            'title' => ['rendered' => 'Hello &#038; welcome'], 'content' => ['rendered' => '<p>Body</p>'], 'excerpt' => ['rendered' => '<p>Short</p>'],
            '_embedded' => ['wp:term' => [[['taxonomy' => 'category', 'name' => 'News', 'slug' => 'news']], [['taxonomy' => 'post_tag', 'name' => 'php', 'slug' => 'php']]]],
        ]], 200, ['X-WP-TotalPages' => '1']),
        'wp.example.com/wp-json/wp/v2/pages*' => Http::response([], 200, ['X-WP-TotalPages' => '0']),
    ]);

    $run = (new Importer(Run::query()->create(['source' => 'wp_url']), qiOptions(['images' => false])))->run(WordPressApi::items('https://wp.example.com'));

    expect($run->counts['posts'])->toBe(1)
        ->and(Post::query()->sole())->title->toBe('Hello & welcome')->excerpt->toBe('Short')
        ->and(Tag::query()->pluck('name')->all())->toBe(['php']);
});

it('keeps WordPress page breaks as separators', function () {
    expect(\QalamImport\Html::clean("Page 1<!--nextpage-->Page 2<!--more-->Page 3"))
        ->toBe("<p>Page 1</p>\n<hr>\n<p>Page 2</p>\n<p>Page 3</p>");
});

it('refuses to download images from private, local or non-http addresses', function () {
    \QalamImport\SafeUrl::resolveUsing(fn (string $host) => match ($host) {
        'intranet.example.com' => ['10.0.0.5'],
        'mixed.example.com' => ['93.184.216.34', '192.168.1.10'],
        'v6local.example.com' => ['fd00::1'],
        default => ['93.184.216.34'],
    });

    foreach (['http://127.0.0.1/a.png', 'http://10.1.2.3/a.png', 'http://172.16.0.1/a.png', 'http://192.168.0.1/a.png', 'http://169.254.169.254/latest/meta-data', 'http://[::1]/a.png', 'http://[fc00::1]/a.png', 'http://[::ffff:127.0.0.1]/a.png', 'http://100.64.0.1/a.png', 'http://0.0.0.0/a.png', 'file:///etc/passwd', 'gopher://example.com/', 'ftp://example.com/a.png', 'http://user:pass@example.com/a.png', 'http://intranet.example.com/a.png', 'http://mixed.example.com/a.png', 'http://v6local.example.com/a.png'] as $url) {
        expect(\QalamImport\SafeUrl::allowed($url))->toBeFalse($url);
    }

    expect(\QalamImport\SafeUrl::allowed('https://cdn.example.com/a.png'))->toBeTrue()
        ->and(\QalamImport\SafeUrl::allowed('http://93.184.216.34/a.png'))->toBeTrue();

    Http::fake();
    $post = Post::factory()->create();
    $task = MediaTask::query()->create(['run_id' => Run::query()->create(['source' => 'wxr'])->id, 'post_id' => $post->id, 'url' => 'http://169.254.169.254/latest/meta-data', 'status' => 'pending']);
    MediaQueue::process($task);

    expect($task->fresh()->status)->toBe('failed')->and($task->fresh()->error)->toBe(__('qalam-import::messages.url_blocked'));
    Http::assertNothingSent();
    \QalamImport\SafeUrl::resolveUsing(null);
});

it('refuses WordPress and Blogger API addresses on private networks', function () {
    \QalamImport\SafeUrl::resolveUsing(fn (string $host) => $host === 'intranet.example.com' ? ['10.0.0.5'] : ['93.184.216.34']);
    Http::fake();

    foreach (['http://127.0.0.1', 'http://169.254.169.254', 'http://intranet.example.com', 'file:///etc'] as $site) {
        expect(fn () => iterator_to_array(WordPressApi::items($site)))->toThrow(RuntimeException::class, __('qalam-import::messages.url_blocked'));
        expect(fn () => iterator_to_array(\QalamImport\Sources\BloggerApi::items($site)))->toThrow(RuntimeException::class, __('qalam-import::messages.url_blocked'));
    }

    Http::assertNothingSent();
});

it('re-checks redirects of API requests and never follows them to private addresses', function () {
    \QalamImport\SafeUrl::resolveUsing(fn () => ['93.184.216.34']);
    Http::fake([
        'wp.example.com/*' => Http::response('', 301, ['Location' => 'http://127.0.0.1:8080/wp-json/wp/v2/posts']),
        'blog.example.com/*' => Http::response('', 302, ['Location' => 'https://blog2.example.com/feeds/posts/default?alt=json']),
        'blog2.example.com/*' => Http::response(['feed' => ['entry' => []]], 200),
    ]);

    expect(fn () => iterator_to_array(WordPressApi::items('https://wp.example.com')))->toThrow(RuntimeException::class, __('qalam-import::messages.url_blocked'));
    expect(iterator_to_array(\QalamImport\Sources\BloggerApi::items('https://blog.example.com', false)))->toBe([]);

    Http::assertNotSent(fn ($request) => str_contains($request->url(), '127.0.0.1'));
    Http::assertSent(fn ($request) => str_starts_with($request->url(), 'https://blog2.example.com/'));
});

it('caps image downloads by declared and received size', function () {
    \QalamImport\SafeUrl::resolveUsing(fn () => ['93.184.216.34']);
    Http::fake([
        'cdn.example.com/declared.png' => Http::response('x', 200, ['Content-Type' => 'image/png', 'Content-Length' => (string) (MediaQueue::MAX_BYTES + 1)]),
        'cdn.example.com/big.png' => Http::response(str_repeat('x', MediaQueue::MAX_BYTES + 1), 200, ['Content-Type' => 'image/png']),
    ]);
    $post = Post::factory()->create();
    $run = Run::query()->create(['source' => 'wxr']);

    foreach (['declared', 'big'] as $name) {
        $task = MediaTask::query()->create(['run_id' => $run->id, 'post_id' => $post->id, 'url' => 'https://cdn.example.com/'.$name.'.png', 'status' => 'pending']);
        MediaQueue::process($task);
        expect($task->fresh()->status)->toBe('failed')->and($task->fresh()->error)->toBe(__('qalam-import::messages.image_too_large'));
    }

    // The curl guard aborts a transfer once it passes the cap.
    $exceeded = false;
    $guard = \QalamImport\SafeHttp::progressGuard(100, $exceeded);
    expect($guard(null, 0, 50, 0, 0))->toBe(0)->and($exceeded)->toBeFalse()
        ->and($guard(null, 0, 101, 0, 0))->toBe(1)->and($exceeded)->toBeTrue()
        ->and(\QalamImport\SafeHttp::progressGuard(100)(null, 500, 0, 0, 0))->toBe(1);
});

it('checks every redirect hop of an image download', function () {
    \QalamImport\SafeUrl::resolveUsing(fn () => ['93.184.216.34']);
    Http::fake(['cdn.example.com/*' => Http::response('', 302, ['Location' => 'http://127.0.0.1/secret.png'])]);
    $post = Post::factory()->create();
    $task = MediaTask::query()->create(['run_id' => Run::query()->create(['source' => 'wxr'])->id, 'post_id' => $post->id, 'url' => 'https://cdn.example.com/a.png', 'status' => 'pending']);

    MediaQueue::process($task);

    expect($task->fresh()->status)->toBe('failed');
    Http::assertSentCount(1);
    \QalamImport\SafeUrl::resolveUsing(null);
});

it('refuses WordPress exports that declare a DOCTYPE, even after a long prolog', function () {
    $file = tempnam(sys_get_temp_dir(), 'wxr');
    file_put_contents($file, '<?xml version="1.0"?>'.str_repeat('<!-- pad -->', 10000)
        .'<!DOCTYPE rss [<!ENTITY a "aaaaaaaaaa"><!ENTITY b "&a;&a;&a;&a;&a;&a;&a;&a;&a;&a;">]>'
        .'<rss xmlns:wp="http://wordpress.org/export/1.2/"><channel><item><title>&b;</title><wp:post_type>post</wp:post_type></item></channel></rss>');

    try {
        expect(fn () => iterator_to_array(Wxr::items($file)))->toThrow(RuntimeException::class);
    } finally {
        @unlink($file);
    }
});

it('rebuilds WordPress menus linked to the imported pages and categories', function () {
    $file = __DIR__.'/fixtures/wordpress-menus.xml';
    $importer = new Importer(Run::query()->create(['source' => 'wxr']), qiOptions(['images' => false]));
    $run = $importer->run(Wxr::items($file));
    expect($importer->menus(Wxr::menus($file)))->toBe(1)->and($run->fresh()->counts['menus'])->toBe(1);

    $menu = \App\Models\Menu::query()->sole();
    $items = \App\Models\MenuItem::query()->where('menu_id', $menu->id)->orderBy('sort')->get();
    $about = \App\Models\Post::query()->where('slug', 'about-us')->sole();
    $news = \App\Models\Category::query()->where('slug', 'news')->sole();

    expect($menu)->name->toBe('القائمة الرئيسية')->location->toBeNull()
        ->and($items->map(fn ($i) => [$i->type, $i->label, $i->target_id, $i->url])->all())->toBe([
            ['page', 'من نحن', $about->id, null],
            ['category', 'الأخبار', $news->id, null],
            ['custom', 'تويتر', null, 'https://x.com/example'],
        ])
        ->and($items[1]->parent_id)->toBe($items[0]->id);
});

it('skips trashed posts, keeps protected posts private and rebuilds category parents', function () {
    $run = (new Importer(Run::query()->create(['source' => 'wxr']), qiOptions(['drafts' => true, 'images' => false])))->run(Wxr::items(__DIR__.'/fixtures/wordpress-edge.xml'));

    expect($run->counts)->toMatchArray(['posts' => 2, 'failed' => 0, 'categories' => 2])
        ->and(Post::query()->where('slug', 'like', 'deleted%')->exists())->toBeFalse()
        ->and(Post::query()->where('slug', 'protected')->sole()->status)->toBe('private');

    $local = Category::query()->where('slug', 'local')->sole();
    expect($local->parent?->slug)->toBe('news')
        ->and(Post::query()->where('slug', 'blocks')->sole()->categories->pluck('slug')->all())->toBe(['local']);
});

it('cleans block editor content without empty paragraphs or leftover shortcodes', function () {
    (new Importer(Run::query()->create(['source' => 'wxr']), qiOptions(['images' => false])))->run(Wxr::items(__DIR__.'/fixtures/wordpress-edge.xml'));
    $html = Post::query()->where('slug', 'blocks')->sole()->content_html;

    expect($html)->toContain('<li>أولاً</li><li>ثانياً</li></ul>')
        ->toContain('<em>شرح الصورة</em>')
        ->toContain('href="https://www.youtube.com/watch?v')
        ->toContain('$row[my_key]')
        ->not->toContain('contact-form-7')
        ->not->toContain('<p></p>');
});

it('strips unknown shortcodes and restores lazy-loaded images in classic content', function () {
    $html = \QalamImport\Html::clean("نص أول [1] باقٍ\n\n[vc_row][vc_column_text]داخل[/vc_column_text][/vc_row]\n\n[elementor-template id=\"4\"]\n\n<ol>\n<li>أ</li>\n</ol>\n\n<img src=\"data:image/gif;base64,AAAA\" data-src=\"https://old.example.com/a.jpg\">");

    expect($html)->toContain('نص أول [1] باقٍ')->toContain('داخل')->toContain('src="https://old.example.com/a.jpg"')
        ->not->toContain('vc_')->not->toContain('elementor')->not->toContain('<p></ol></p>')->not->toContain('data:image');
});

it('imports WordPress authors when asked and rewrites links between the imported posts', function () {
    $existing = \App\Models\User::factory()->create(['email' => 'existing@example.com']);
    $admin = \App\Models\User::factory()->role('admin')->create();
    $file = __DIR__.'/fixtures/wordpress-authors.xml';

    $run = (new Importer(Run::query()->create(['source' => 'wxr']), qiOptions(['authors' => true, 'images' => false, 'author_id' => $admin->id])))->run(Wxr::items($file));

    expect($run->status)->toBe('done')->and($run->counts)->toMatchArray(['posts' => 2, 'pages' => 1, 'authors' => 1, 'links' => 4]);

    $huda = \App\Models\User::query()->where('email', 'huda@example.com')->sole();
    $first = Post::query()->where('slug', 'first')->sole();
    $second = Post::query()->where('slug', 'second')->sole();
    $about = Post::query()->where('slug', 'about')->sole();

    expect($huda)->name->toBe('هدى')->and($huda->hasRole('author'))->toBeTrue()
        ->and($first->author_id)->toBe($huda->id)
        ->and($second->author_id)->toBe($existing->id)
        ->and($about->author_id)->toBe($huda->id)
        ->and(\App\Models\User::query()->where('email', 'existing@example.com')->count())->toBe(1);

    $html = $first->fresh()->content_html;
    expect($html)->toContain('href="'.\App\Themes\ViewData::postUrl($second).'"')
        ->toContain('href="'.\App\Themes\ViewData::postUrl($about).'"')
        ->toContain('/category/news"')
        ->toContain('https://elsewhere.example/x')
        ->not->toContain('old.example.com')
        ->and($second->fresh()->content_html)->toContain('href="'.\App\Themes\ViewData::postUrl($first).'"');

    $plain = (new Importer(Run::query()->create(['source' => 'wxr']), qiOptions(['images' => false, 'author_id' => $admin->id])))->item(['type' => 'post', 'status' => 'published', 'title' => 'Third', 'slug' => 'third', 'html' => '<p>x</p>', 'excerpt' => '', 'published_at' => null, 'categories' => [], 'tags' => [], 'image' => null, 'old_url' => '', 'old_id' => '99', 'comments' => [], 'author' => ['login' => 'huda', 'email' => 'new@example.com', 'name' => 'New']]);
    expect($plain->author_id)->toBe($admin->id)
        ->and(\App\Models\User::query()->where('email', 'new@example.com')->exists())->toBeFalse();
});
