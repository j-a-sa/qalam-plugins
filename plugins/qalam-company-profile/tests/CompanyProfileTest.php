<?php

use App\Models\Post;
use App\Models\User;
use App\Plugins\PluginManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use QalamCompanyProfile\Config;
use QalamCompanyProfile\Filament\ProfilePage;
use QalamCompanyProfile\Profile;
use Tests\TestCase;

pest()->extend(TestCase::class)->use(RefreshDatabase::class);

beforeEach(function () {
    expect(app(PluginManager::class)->activate('qalam-saudi-business'))->toBe([])
        ->and(app(PluginManager::class)->activate('qalam-company-profile'))->toBe([]);
});

function qcpSections(array $sections): void
{
    Config::save(['sections' => array_map(fn (array $s) => ['type' => $s[0], 'data' => $s[1] ?? []], $sections)]);
}

it('renders a book with cover, back cover and a print setup for the chosen orientation', function () {
    Config::save(['company_name' => 'شركة الريشة', 'slogan' => 'نكتب المستقبل', 'edition' => 'الملف التعريفي ٢٠٢٦']);
    qcpSections([['about', ['body' => "نحن شركة سعودية.\n\nنعمل منذ ٢٠١٠."]]]);

    $this->get('/company-profile')->assertOk()
        ->assertSee('<html lang="ar" dir="rtl">', false)
        ->assertSee('شركة الريشة')
        ->assertSee('نكتب المستقبل')
        // The site uses Western numerals by default, so a typed ٢٠٢٦ follows suit.
        ->assertSee('الملف التعريفي 2026')
        ->assertSee('@page{size:A4 portrait', false)
        ->assertSee('class="sheet full cover solo"', false)
        ->assertSee('class="sheet full back solo"', false)
        ->assertSee('<p class="lead">نحن شركة سعودية.</p>', false)
        ->assertSee('window.print()', false)
        ->assertSee('data-viewer="book"', false)
        ->assertSee('data-view-toggle', false);

    Config::save(['orientation' => 'landscape', 'design' => 'classic', 'back_cover' => false, 'viewer' => 'pages']);

    $this->get('/company-profile')->assertOk()
        ->assertSee('@page{size:A4 landscape', false)
        ->assertSee('design-classic', false)
        ->assertSee('data-viewer="pages"', false)
        ->assertDontSee('class="sheet full back solo"', false);

    Config::save(['viewer' => 'sideways']);
    $this->get('/company-profile')->assertOk()->assertSee('data-viewer="book"', false);

    foreach (['curves', 'side', 'heritage', 'bold', 'luxury', 'soft', 'tech'] as $design) {
        Config::save(['design' => $design]);
        $this->get('/company-profile')->assertOk()->assertSee('<body class="design-'.$design.' landscape">', false);
    }

    Config::save(['design' => 'fancy']);
    $this->get('/company-profile')->assertOk()->assertSee('<body class="design-modern landscape">', false);
});

it('reflows the pages to the screen width on phones without touching the printed layout', function () {
    qcpSections([['about', ['body' => 'نحن شركة سعودية.']]]);

    $html = $this->get('/company-profile')->assertOk()->getContent();
    $phone = strpos($html, '@media screen and (max-width:719px){');
    $print = strpos($html, '@media print{');

    expect($phone)->not->toBeFalse()->and($print)->toBeGreaterThan($phone)
        ->and(substr($html, $phone, $print - $phone))
        ->toContain('.book,.book.spread{zoom:1;')
        ->toContain('.sheet{width:calc(100% - 20px);min-height:0;')
        ->toContain('grid-template-columns:minmax(0,1fr)')
        // Safari sizes logo columns from the image's natural width unless they may shrink and have a real height.
        ->toContain('.g-logos{grid-template-columns:repeat(3,minmax(0,1fr))')
        ->toContain('.logo-box{aspect-ratio:auto;height:76px');
});

it('downloads the PDF from a hidden paper-size copy of the profile on every device', function () {
    Config::save(['company_name' => 'شركة الريشة']);

    $page = $this->get('/company-profile')->assertOk()->getContent();

    expect($page)->toContain('<button type="button" class="bar__btn" data-pdf ')
        ->not->toContain('onclick="window.print()"')
        ->toContain("url.searchParams.set('pdf', '1')")
        ->toContain('a.download = '.json_encode('شركة الريشة - الملف التعريفي.pdf'))
        ->not->toContain('company-profile/capture.js')
        ->not->toContain('window.qcpPdf');

    $paper = substr($page, 0, strpos($page, '@media screen and (max-width:719px){'));

    expect($paper)->toContain('.g-logos{grid-template-columns:repeat(4,minmax(0,1fr));gap:4mm}')
        ->toContain('.logo-box img{width:auto;height:auto;max-width:100%;max-height:20mm;')
        ->toContain('.grid>*{min-width:0}');

    $frame = $this->get('/company-profile?pdf=1')->assertOk()->assertHeader('X-Robots-Tag', 'noindex')->getContent();

    expect($frame)->toContain('/company-profile/capture.js?v=4.7.0')
        ->toContain('window.qcpPdf = function')
        ->toContain('/Filter/DCTDecode')
        ->not->toContain("pdfBtn.addEventListener('click', savePdf)");

    $script = $this->get('/company-profile/capture.js?v=4.7.0')->assertOk();

    expect($script->headers->get('Content-Type'))->toStartWith('text/javascript')
        ->and($script->headers->get('Cache-Control'))->toContain('immutable')
        ->and(file_get_contents($script->baseResponse->getFile()->getPathname()))->toContain('modernScreenshot');
});

it('stacks the curves cover on phones and prints solid bands from iPhones and iPads', function () {
    Config::save(['design' => 'curves']);

    $html = $this->get('/company-profile')->assertOk()->getContent();
    $phone = strpos($html, '@media screen and (max-width:719px){');
    $print = strpos($html, '@media print{');

    expect(substr($html, $phone, $print - $phone))
        ->toContain('.design-curves .sheet.cover{aspect-ratio:auto}')
        ->toContain('.design-curves .cv__main{position:relative;inset:auto;height:auto;')
        ->and(substr($html, $print))
        ->toContain('@supports (-webkit-touch-callout:none){.design-curves,.design-side{--pat:none}.design-heritage{--orn:none}');
});

it('numbers the sections, lists them in the contents and leaves out empty or hidden ones', function () {
    qcpSections([
        ['toc'],
        ['about', ['body' => 'من نحن']],
        ['vision', ['vision' => 'أن نكون الأفضل', 'values' => "الأمانة\nالإتقان"]],
        ['services', ['source' => 'manual', 'items' => [['title' => 'تصميم المواقع', 'description' => 'مواقع سريعة']]]],
        ['stats', ['items' => [['value' => '+120', 'label' => 'عميل']]]],
        ['team', ['members' => [['name' => 'سارة', 'role' => 'المديرة التنفيذية']]]],
        ['text', ['title' => 'مخفي', 'body' => 'لا يظهر', 'hidden' => true]],
        ['text', ['title' => 'فارغ', 'body' => '']],
        ['contact', ['phone' => '+966 11 000 0000', 'email' => 'info@example.com']],
    ]);

    $sections = Profile::current()->sections();

    expect(array_column($sections, 'type'))->toBe(['toc', 'about', 'vision', 'services', 'stats', 'team', 'contact'])
        ->and($sections[0]['entries'])->toHaveCount(6)
        ->and($sections[0]['entries'][0])->toBe(['number' => '01', 'title' => 'من نحن'])
        ->and($sections[6]['number'])->toBe('06');

    $this->get('/company-profile')->assertOk()
        ->assertSee('أن نكون الأفضل')
        ->assertSee('<span class="chip">الإتقان</span>', false)
        ->assertSee('تصميم المواقع')
        ->assertSee('+120')
        ->assertSee('المديرة التنفيذية')
        ->assertSee('href="tel:+966110000000"', false)
        ->assertSee('href="mailto:info@example.com"', false)
        ->assertDontSee('لا يظهر');
});

it('uses a published site page as a section and skips unpublished ones', function () {
    $page = Post::factory()->page()->published()->create(['title' => 'قصتنا', 'content' => ['type' => 'doc', 'content' => [['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => 'بدأنا من غرفة صغيرة']]]]]]);
    $draft = Post::factory()->page()->create(['status' => Post::DRAFT, 'title' => 'مسودة']);

    qcpSections([['about', ['source' => 'page', 'page_id' => $page->id]], ['page', ['page_id' => $draft->id]]]);

    $sections = Profile::current()->sections();

    expect($sections)->toHaveCount(1)
        ->and($sections[0]['title'])->toBe('قصتنا');

    $this->get('/company-profile')->assertOk()->assertSee('بدأنا من غرفة صغيرة')->assertDontSee('مسودة');
});

it('lets sections share a page, take their own or the page title, and show icons and banners', function () {
    $page = Post::factory()->page()->published()->create(['title' => 'قصتنا', 'content' => ['type' => 'doc', 'content' => [['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => 'بدأنا من غرفة صغيرة']]]]]]);

    qcpSections([
        ['about', ['source' => 'page', 'page_id' => $page->id]],
        ['services', ['title' => 'لماذا نحن؟', 'new_page' => 'continue', 'items' => [
            ['title' => 'خبرة عميقة', 'icon' => 'trophy'],
            ['title' => 'أيقونة غير مسموحة', 'icon' => '../../.env'],
        ]]],
        ['page', ['title' => 'عنوان مخصص', 'page_id' => $page->id]],
        ['text', ['body' => 'نص مع صورة', 'image' => 'company-profile/wide.jpg', 'image_layout' => 'banner']],
    ]);

    $html = $this->get('/company-profile')->assertOk()->getContent();

    // The second page section is short, so with the automatic page break it shares the first page.
    expect(substr_count($html, '<section class="sheet section-'))->toBe(2)
        ->and($html)->toContain('<h2>قصتنا</h2>')
        ->toContain('<h2>لماذا نحن؟</h2>')
        ->toContain('<h2>عنوان مخصص</h2>')
        ->toContain('<img class="banner" src="')
        ->and(substr_count($html, 'class="card__icon"'))->toBe(1)
        ->and($html)->toContain('<div class="card__index">02</div>');
});

it('pulls portfolio projects only while the portfolio plugin is active', function () {
    qcpSections([['portfolio', ['limit' => 6]]]);
    expect(Profile::current()->sections())->toBe([]);

    expect(app(PluginManager::class)->activate('qalam-portfolio'))->toBe([]);
    \QalamPortfolio\Models\Project::query()->create(['title' => 'متجر العطور', 'client' => 'الريحان', 'year' => '2026', 'is_published' => true]);
    \QalamPortfolio\Models\Project::query()->create(['title' => 'مشروع مخفي', 'is_published' => false]);

    $this->get('/company-profile')->assertOk()->assertSee('متجر العطور')->assertSee('الريحان')->assertDontSee('مشروع مخفي');
});

it('shows legal details and contact fallbacks from the Saudi business plugin', function () {
    expect(app(PluginManager::class)->activate('qalam-saudi-business'))->toBe([]);
    \QalamSaudiBusiness\Config::save(['legal_name_ar' => 'شركة جمعة الأعمال', 'cr_number' => '7001234567', 'vat_number' => '300000000000003', 'phone' => '+966 11 111 1111']);

    qcpSections([['legal'], ['contact']]);

    $this->get('/company-profile')->assertOk()
        ->assertSee('شركة جمعة الأعمال')
        ->assertSee('<bdi dir="ltr">7001234567</bdi>', false)
        ->assertSee('300000000000003')
        ->assertSee('href="tel:+966111111111"', false);
});

it('respects the access setting, with an admin preview that always works', function () {
    Config::save(['access' => 'off']);
    $this->get('/company-profile')->assertNotFound();

    Config::save(['access' => 'users']);
    $this->get('/company-profile')->assertRedirect();

    $this->actingAs(User::factory()->role('author')->create());
    $this->get('/company-profile')->assertOk();

    Config::save(['access' => 'off']);
    $this->get('/company-profile?preview=1')->assertNotFound();

    $this->actingAs(User::factory()->role('admin')->create());
    $this->get('/company-profile?preview=1')->assertOk()->assertSee('class="notice"', false);
});

it('uses theme colours or custom ones and validates them', function () {
    Config::save(['use_theme_colors' => false, 'primary' => '#123456', 'accent' => 'red;}body{display:none']);

    expect(Profile::current()->colors())->toBe(['primary' => '#123456', 'accent' => '#F3A73A']);

    $this->get('/company-profile')->assertOk()->assertSee('--p:#123456;--a:#F3A73A', false)->assertDontSee('red;}body', false)
        // Blocks embedded from site pages read the theme tokens, so they get the profile colours too.
        ->assertSee('--q-primary:#123456;--q-accent:#F3A73A', false)
        ->assertSee('--color-primary:#123456', false);
});

it('prints a site page without its calls to action, buttons, forms or embeds', function () {
    expect(app(PluginManager::class)->activate('qalam-sections'))->toBe([]);
    $block = fn (string $id, array $config) => ['type' => 'customBlock', 'attrs' => ['id' => 'qalam-section-'.$id, 'config' => $config]];

    $page = Post::factory()->page()->published()->create(['title' => 'من نحن', 'content' => ['type' => 'doc', 'content' => [
        $block('hero', ['heading' => 'نبني حضورك الرقمي', 'text' => 'شركة سعودية منذ ٢٠١٢', 'primary_label' => 'اطلب عرض سعر', 'primary_url' => '/contact', 'full_width' => true, 'tone' => 'light', 'background' => '#111111']),
        ['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => 'نعمل مع الشركات الصغيرة والمتوسطة']]],
        $block('split', ['heading' => 'لماذا نحن', 'bullets' => "خبرة\nسرعة", 'button_label' => 'احجز موعداً', 'button_url' => '/book']),
        $block('cta', ['heading' => 'جاهز للبدء؟', 'text' => 'كلمنا اليوم', 'primary_label' => 'ابدأ الآن', 'primary_url' => '/start', 'full_width' => true, 'tone' => 'light', 'background' => '#000000']),
    ]]]);

    qcpSections([['about', ['source' => 'page', 'page_id' => $page->id]]]);

    $section = Profile::current()->sections()[0];
    expect($section['layout'])->toBe('html')
        ->and($section['html'])->toContain('نبني حضورك الرقمي')
        ->toContain('شركة سعودية منذ ٢٠١٢')
        ->toContain('نعمل مع الشركات الصغيرة والمتوسطة')
        ->toContain('<li>خبرة</li>')
        ->not->toContain('اطلب عرض سعر')
        ->not->toContain('احجز موعداً')
        ->not->toContain('جاهز للبدء؟')
        ->not->toContain('data-qalam-section="cta"')
        ->not->toContain('class="qs-btn')
        ->not->toContain('background:#111111')
        ->not->toMatch('/class="[^"]*\b(qs-full|qs-light)\b/');

    $this->get('/company-profile')->assertOk()->assertSee('نبني حضورك الرقمي')->assertDontSee('ابدأ الآن');
});

it('strips forms, embeds and button links from page HTML and keeps Arabic text intact', function () {
    $html = \QalamCompanyProfile\Printable::html(
        '<h2>خدماتنا</h2><p>نص <a href="/about">رابط عادي</a></p>'
        .'<div class="qalam-form-embed" data-qalam-form="contact"></div><form><input name="q"><button>إرسال</button></form>'
        .'<iframe src="https://maps.example/embed"></iframe><video src="a.mp4"></video>'
        .'<p><a class="btn btn-primary" href="/quote">اطلب الآن</a> <a class="wp-element-button" href="/x">زر</a></p>'
        .'<img src="/uploads/a.jpg" loading="lazy" alt="">'
    );

    expect($html)->toContain('<h2>خدماتنا</h2>')
        ->toContain('<a href="/about">رابط عادي</a>')
        ->toContain('<img src="/uploads/a.jpg" alt="">')
        ->not->toContain('qalam-form-embed')
        ->not->toContain('<form')
        ->not->toContain('<iframe')
        ->not->toContain('<video')
        ->not->toContain('اطلب الآن')
        ->not->toContain('زر<');
});

it('falls back to the page excerpt and first picture when a page is only calls to action', function () {
    expect(app(PluginManager::class)->activate('qalam-sections'))->toBe([]);

    $page = Post::factory()->page()->published()->create(['title' => 'تواصل', 'excerpt' => 'نخدم عملاءنا في كل مناطق المملكة', 'content' => ['type' => 'doc', 'content' => [
        ['type' => 'customBlock', 'attrs' => ['id' => 'qalam-section-cta', 'config' => ['heading' => 'اتصل بنا', 'primary_label' => 'اتصل', 'primary_url' => 'tel:+966']]],
    ]]]);

    qcpSections([['about', ['source' => 'page', 'page_id' => $page->id]]]);

    $section = Profile::current()->sections()[0];
    expect($section['layout'])->toBe('text')
        ->and($section['paragraphs'])->toBe(['نخدم عملاءنا في كل مناطق المملكة'])
        ->and($section['title'])->toBe('تواصل');

    $this->get('/company-profile')->assertOk()->assertDontSee('>اتصل<', false);
});

it('lists child pages or category posts as services, linked on screen only', function () {
    $parent = Post::factory()->page()->published()->create(['title' => 'خدماتنا']);
    Post::factory()->page()->published()->create(['title' => 'تصميم المواقع', 'parent_id' => $parent->id, 'menu_order' => 2, 'excerpt' => 'مواقع سريعة']);
    Post::factory()->page()->published()->create(['title' => 'المتاجر', 'parent_id' => $parent->id, 'menu_order' => 1]);
    Post::factory()->page()->create(['status' => Post::DRAFT, 'title' => 'خدمة مسودة', 'parent_id' => $parent->id]);

    qcpSections([['services', ['source' => 'children', 'parent_id' => (string) $parent->id]]]);
    expect(array_column(Profile::current()->sections()[0]['items'], 'title'))->toBe(['المتاجر', 'تصميم المواقع']);

    $html = $this->get('/company-profile')->assertOk()->assertSee('مواقع سريعة')->assertDontSee('خدمة مسودة')->getContent();
    expect($html)->toMatch('~<h3><a href="[^"]+" data-web-link>المتاجر</a></h3>~');
    expect($this->get('/company-profile?print=1')->getContent())->toContain('<h3>المتاجر</h3>')->not->toContain('data-web-link>');

    $category = \App\Models\Category::query()->create(['name' => 'حلول', 'slug' => 'solutions', 'locale' => 'ar']);
    Post::factory()->published()->create(['title' => 'استضافة مدارة'])->categories()->attach($category);

    qcpSections([['services', ['source' => 'category', 'category_id' => $category->id]]]);
    expect(array_column(Profile::current()->sections()[0]['items'], 'title'))->toBe(['استضافة مدارة']);

    // A parent page without children falls back to the typed list, or leaves the section out.
    $empty = Post::factory()->page()->published()->create(['title' => 'فارغة']);
    qcpSections([['services', ['source' => 'children', 'parent_id' => $empty->id, 'items' => [['title' => 'استشارات']]]]]);
    expect(array_column(Profile::current()->sections()[0]['items'], 'title'))->toBe(['استشارات']);

    qcpSections([['services', ['source' => 'children', 'parent_id' => 999999]], ['services', ['source' => 'category']]]);
    expect(Profile::current()->sections())->toBe([]);
    $this->get('/company-profile')->assertOk();
});

it('lets short sections share a page automatically, and honours always and continue', function () {
    qcpSections([
        ['toc'],
        ['text', ['title' => 'أ', 'body' => 'فقرة قصيرة']],
        ['text', ['title' => 'ب', 'body' => 'فقرة قصيرة']],
        ['text', ['title' => 'ج', 'body' => 'فقرة قصيرة', 'new_page' => 'always']],
        ['text', ['title' => 'د', 'body' => str_repeat('نص طويل جداً يملأ الصفحة. ', 300), 'new_page' => 'auto']],
        ['text', ['title' => 'هـ', 'body' => 'فقرة', 'new_page' => 'continue']],
    ]);

    $pages = array_map(fn (array $page) => array_column($page, 'title'), Profile::current()->pages());

    expect($pages)->toBe([['المحتويات'], ['أ', 'ب'], ['ج'], ['د', 'هـ']]);

    $html = $this->get('/company-profile')->assertOk()->getContent();
    expect(substr_count($html, '<section class="sheet section-'))->toBe(4)
        ->and($html)->toContain('class="sec sec-text is-keep"');
});

it('uses the site address for the QR code and website, not the host it is opened from', function () {
    config(['app.url' => 'https://www.alreesha.sa']);
    qcpSections([['contact', ['email' => 'info@example.com']]]);

    $profile = Profile::current();
    $meta = $profile->meta();

    expect($meta['url'])->toBe('https://www.alreesha.sa')
        ->and($meta['host'])->toBe('www.alreesha.sa')
        ->and($meta['qr'])->toBe($profile->qr('https://www.alreesha.sa'))
        ->and(collect($profile->sections()[0]['items'])->firstWhere('icon', 'globe')['url'])->toBe('https://www.alreesha.sa');

    $this->get('http://localhost/company-profile')->assertOk()
        ->assertSee('www.alreesha.sa')
        ->assertSee('href="https://www.alreesha.sa"', false)
        ->assertDontSee('>localhost<', false);
});

it('writes numbers with the site numerals setting on the cover, contents and page numbers', function () {
    app(\App\Core\Settings\Settings::class)->setMany(['datetime.numerals' => 'arabic']);
    qcpSections([['toc'], ['about', ['body' => 'من نحن']], ['services', ['items' => [['title' => 'خدمة']]]]]);

    $year = \App\Core\Arabic\ArabicText::toArabicDigits((string) now()->year);
    $sections = Profile::current()->sections();

    expect($sections[0]['entries'][0]['number'])->toBe('٠١')
        ->and($sections[2]['number'])->toBe('٠٢');

    $this->get('/company-profile')->assertOk()
        ->assertSee('الملف التعريفي '.$year)
        ->assertSee('<span class="sh__n">٠١</span>', false)
        ->assertSee('<div class="card__index">٠١</div>', false)
        ->assertSee('counter(page, arabic-indic)', false)
        ->assertSee('var arabicDigits = true', false);

    // Typed Western digits follow the setting too; an English profile keeps 0-9.
    Config::save(['edition' => 'Edition 2026']);
    expect(Profile::current()->meta()['edition'])->toBe('Edition ٢٠٢٦');

    Config::save(['language' => 'en']);
    expect(Profile::current()->meta()['edition'])->toBe('Edition 2026')
        ->and(Profile::current()->sections()[1]['number'])->toBe('01');

    app(\App\Core\Settings\Settings::class)->setMany(['datetime.numerals' => 'western']);
    Config::save(['language' => 'ar', 'edition' => 'الملف التعريفي ٢٠٢٦']);
    $this->get('/company-profile')->assertOk()->assertSee('الملف التعريفي 2026')->assertSee('counter(page);', false);
});

it('puts a light cover logo on dark covers and a white plate behind the regular logo otherwise', function () {
    Config::save(['logo' => 'company-profile/dark.png', 'cover_logo' => 'company-profile/white.png', 'design' => 'modern']);

    $this->get('/company-profile')->assertOk()
        ->assertSee('<img class="cv__logo" src="'.Storage::disk('uploads')->url('company-profile/white.png').'"', false)
        ->assertSee('<img class="bk__logo" src="'.Storage::disk('uploads')->url('company-profile/white.png').'"', false);

    Config::save(['cover_logo' => null]);
    $this->get('/company-profile')->assertOk()
        ->assertSee('<img class="cv__logo is-plate" src="'.Storage::disk('uploads')->url('company-profile/dark.png').'"', false);

    // A light cover never uses the white logo.
    Config::save(['cover_logo' => 'company-profile/white.png', 'design' => 'classic']);
    $this->get('/company-profile')->assertOk()
        ->assertSee('<img class="cv__logo" src="'.Storage::disk('uploads')->url('company-profile/dark.png').'"', false)
        ->assertDontSee('cv__logo is-plate', false);
});

it('lists the profile in the sitemap and footer only when public and asked for', function () {
    $this->get('/sitemap.xml')->assertOk()->assertSee(url('/company-profile'));
    $this->get('/')->assertDontSee('qcp-footer-link', false);

    Config::save(['footer_link' => true]);
    $this->get('/')->assertSee('qcp-footer-link', false);

    Config::save(['access' => 'users']);
    $this->get('/')->assertDontSee('qcp-footer-link', false);
    $this->get('/sitemap.xml')->assertDontSee(url('/company-profile'));
});

it('draws a QR code for the website when enabled', function () {
    qcpSections([['contact', ['email' => 'info@example.com']]]);

    $html = $this->get('/company-profile')->assertOk()->getContent();
    expect(substr_count($html, '<svg xmlns="http://www.w3.org/2000/svg"'))->toBeGreaterThanOrEqual(2);

    Config::save(['qr' => false]);
    expect(substr_count($this->get('/company-profile')->getContent(), 'class="qr__code"'))->toBe(0);
})->skip(! class_exists(\chillerlan\QRCode\QRCode::class), 'QR library not installed');

it('saves the settings page for administrators only', function () {
    $this->actingAs(User::factory()->role('editor')->create());
    $this->get('/admin/qalam-company-profile')->assertForbidden();

    $this->actingAs(User::factory()->role('admin')->create());

    Livewire::test(ProfilePage::class)
        ->assertSee('الأقسام')
        ->assertFormFieldExists('cover_logo')
        ->fillForm(['company_name' => 'الريشة', 'orientation' => 'landscape', 'design' => 'minimal', 'viewer' => 'pages', 'access' => 'users'])
        ->call('save')
        ->assertHasNoFormErrors();

    expect(Config::get())
        ->company_name->toBe('الريشة')
        ->orientation->toBe('landscape')
        ->design->toBe('minimal')
        ->viewer->toBe('pages')
        ->access->toBe('users')
        ->and(collect(Config::get()['sections'])->pluck('type')->all())->toContain('about', 'contact');
});

it('loads the qalam-sections stylesheet in the book head now that sections no longer inline it', function () {
    expect(app(PluginManager::class)->activate('qalam-sections'))->toBe([]);

    $html = $this->get('/company-profile')->assertOk()->getContent();
    $head = substr($html, 0, (int) strpos($html, '</head>'));

    expect(substr_count($html, 'id="qalam-sections-css"'))->toBe(1)
        ->and($head)->toContain('id="qalam-sections-css"');
});

it('names client logos in the profile language when testimonials stores names per language', function () {
    expect(app(PluginManager::class)->activate('qalam-testimonials'))->toBe([]);
    \Illuminate\Support\Facades\Storage::fake('uploads')->put('testimonials/logos/a.png', 'png');
    \QalamTestimonials\Models\Logo::query()->create(['names' => ['ar' => 'شركة الريشة', 'en' => 'Feather Co'], 'image' => 'testimonials/logos/a.png']);
    qcpSections([['clients']]);

    Config::save(['language' => 'en']);
    expect($this->get('/company-profile')->assertOk()->getContent())->toContain('Feather Co')->not->toContain('شركة الريشة');

    Config::save(['language' => 'ar']);
    expect($this->get('/company-profile')->assertOk()->getContent())->toContain('شركة الريشة');
});

it('only links the contact website when it is an http(s) URL', function () {
    qcpSections([['contact', ['website' => 'javascript://x%0aalert(1)', 'email' => 'info@example.com']]]);

    $items = collect(Profile::current()->sections()[0]['items']);
    expect($items->firstWhere('icon', 'globe'))->toBeNull();
    $this->get('/company-profile')->assertOk()->assertDontSee('javascript:', false);

    qcpSections([['contact', ['website' => 'https://example.com/about']]]);
    expect(collect(Profile::current()->sections()[0]['items'])->firstWhere('icon', 'globe')['url'])->toBe('https://example.com/about');
});

it('serves the profile and its PDF script without starting a visitor session', function () {
    Config::save(['access' => 'public']);

    $this->get('/company-profile')->assertOk()->assertCookieMissing(config('session.cookie'))->assertCookieMissing('XSRF-TOKEN');
    $this->get('/company-profile/capture.js')->assertOk()->assertCookieMissing(config('session.cookie'));
});
