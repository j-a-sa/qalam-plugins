<?php

use App\Core\Settings\Settings;
use App\Models\Post;
use App\Models\User;
use App\Plugins\PluginManager;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use QalamBranches\Filament\Resources\Branches\Pages\CreateBranch;
use QalamBranches\Models\Branch;
use Tests\TestCase;

pest()->extend(TestCase::class)->use(RefreshDatabase::class);

beforeEach(function () {
    expect(app(PluginManager::class)->activate('qalam-branches'))->toBe([]);
    $week = fn (array $day) => array_fill_keys(['sun', 'mon', 'tue', 'wed', 'thu'], $day);
    $this->olaya = Branch::query()->create([
        'name' => 'فرع العليا', 'city' => 'الرياض', 'district' => 'العليا', 'address' => 'طريق الملك فهد', 'phone' => '٠١١ ٢٣٤ ٥٦٧٨', 'whatsapp' => '0551234567',
        'lat' => 24.6907, 'lng' => 46.6853, 'postal_code' => '12211',
        'hours' => $week(['open' => true, 'from' => '09:00', 'to' => '13:00', 'from2' => '16:00', 'to2' => '23:00']) + ['fri' => ['open' => false], 'sat' => ['open' => true, 'from' => '16:00', 'to' => '02:00']],
        'hours_note' => 'تتغير الأوقات في رمضان',
    ]);
    $this->jeddah = Branch::query()->create(['name' => 'فرع التحلية', 'city' => 'جدة', 'address' => 'شارع التحلية', 'hours' => array_fill_keys(Branch::DAYS, ['open' => true, 'from' => '00:00', 'to' => '00:00'])]);
    $this->closed = Branch::query()->create(['name' => 'فرع مغلق', 'city' => 'الدمام', 'is_active' => false]);
});

function qbAt(string $when): CarbonImmutable
{
    return CarbonImmutable::parse($when, 'Asia/Riyadh');
}

it('knows when a branch is open across shifts, overnight hours and 24-hour days', function (string $when, ?bool $open, ?int $until, ?array $opens) {
    $status = $this->olaya->statusAt(qbAt($when));

    expect($status['open'])->toBe($open)->and($status['until'])->toBe($until)
        ->and($status['opens'] ? [$status['opens']['day'], $status['opens']['at'], $status['opens']['offset']] : null)->toBe($opens);
})->with([
    'Sunday morning' => ['2026-12-13 10:00', true, 13 * 60, null],
    'Sunday break' => ['2026-12-13 14:00', false, null, ['sun', 16 * 60, 0]],
    'Sunday night' => ['2026-12-13 23:30', false, null, ['mon', 9 * 60, 1]],
    'Thursday night' => ['2026-12-17 23:30', false, null, ['sat', 16 * 60, 2]],
    'Friday' => ['2026-12-18 12:00', false, null, ['sat', 16 * 60, 1]],
    'Saturday evening' => ['2026-12-19 23:00', true, 2 * 60, null],
    'after midnight into Sunday' => ['2026-12-20 01:30', true, 2 * 60, null],
    'Sunday early' => ['2026-12-20 03:00', false, null, ['sun', 9 * 60, 0]],
]);

it('words the status for visitors', function () {
    app()->setLocale('en');

    expect($this->olaya->statusText(qbAt('2026-12-13 10:00')))->toBe('Open now · until 1:00 PM')
        ->and($this->olaya->statusText(qbAt('2026-12-13 14:00')))->toBe('Closed now · opens at 4:00 PM')
        ->and($this->olaya->statusText(qbAt('2026-12-13 23:30')))->toBe('Closed now · opens tomorrow at 9:00 AM')
        ->and($this->olaya->statusText(qbAt('2026-12-17 23:30')))->toBe('Closed now · opens Saturday at 4:00 PM')
        ->and($this->jeddah->statusText(qbAt('2026-12-18 03:00')))->toBe('Open now · 24 hours')
        ->and(Branch::query()->create(['name' => 'بلا أوقات', 'city' => 'مكة'])->statusText())->toBeNull();

    app()->setLocale('ar');
    expect($this->olaya->statusText(qbAt('2026-12-13 10:00')))->toBe('مفتوح الآن · حتى 1:00 م');
});

it('lists active branches with a city filter, a badge and structured data', function () {
    $this->get('/branches')->assertOk()
        ->assertSee('فروعنا')->assertSee('فرع العليا')->assertSee('فرع التحلية')->assertDontSee('فرع مغلق')
        ->assertSee('<option value="جدة"', false)->assertSee('مفتوح الآن · 24 ساعة')
        ->assertSee('"@graph"', false)->assertSee('"@type":"LocalBusiness"', false)
        ->assertSee('https://wa.me/966551234567', false)->assertSee('tel:0112345678', false);

    $this->get('/branches?city='.urlencode('جدة'))->assertOk()->assertSee('فرع التحلية')->assertDontSee('فرع العليا')->assertSee('noindex', false);
    $this->get('/branches?city='.urlencode('الدمام'))->assertOk()->assertSee('فرع العليا')->assertSee('فرع التحلية');

    expect(collect(\QalamBranches\Plugin::sitemap())->pluck('loc')->all())->toContain(url('/branches'), $this->olaya->url())->not->toContain($this->closed->url());
});

it('shows each branch with its hours, map and LocalBusiness data', function () {
    app(Settings::class)->set('plugin.qalam-branches', ['business_type' => 'Restaurant', 'country' => 'sa', 'map_embed' => true]);
    $this->travelTo(qbAt('2026-12-13 10:00'));

    $response = $this->get($this->olaya->url())->assertOk()
        ->assertSee('فرع العليا')->assertSee('طريق الملك فهد (12211)')->assertSee('تتغير الأوقات في رمضان')
        ->assertSee('maps.google.com/maps?q=24.6907,46.6853', false)
        ->assertSee('google.com/maps/dir/?api=1&amp;destination=24.6907,46.6853', false)
        ->assertSee('9:00 ص – 1:00 م، 4:00 م – 11:00 م')->assertSee('مغلق')
        ->assertSeeInOrder(['الأحد', 'الاثنين', 'السبت']);

    preg_match('~<script type="application/ld\+json"[^>]*>(.+?)</script>~s', $response->getContent(), $m);
    $schema = json_decode($m[1], true);

    expect($schema['@type'])->toBe('Restaurant')
        ->and($schema['address']['addressCountry'])->toBe('SA')
        ->and($schema['address']['addressLocality'])->toBe('الرياض')
        ->and($schema['geo']['latitude'])->toBe(24.6907)
        ->and($schema['telephone'])->toBe('0112345678')
        ->and(collect($schema['openingHoursSpecification'])->where('dayOfWeek', 'https://schema.org/Saturday')->first())->toMatchArray(['opens' => '16:00', 'closes' => '02:00'])
        ->and(collect($schema['openingHoursSpecification'])->where('dayOfWeek', 'https://schema.org/Sunday')->count())->toBe(2)
        ->and(collect($schema['openingHoursSpecification'])->where('dayOfWeek', 'https://schema.org/Friday')->count())->toBe(0);

    app(Settings::class)->set('plugin.qalam-branches', ['map_embed' => false]);
    $this->get($this->olaya->url())->assertOk()->assertDontSee('<iframe', false);
    $this->get($this->closed->url())->assertNotFound();
});

it('lists branches inside any page through the block', function () {
    $page = Post::factory()->published()->page()->create(['title' => 'تواصل معنا', 'slug' => 'contact']);
    Post::query()->whereKey($page->id)->update(['content_html' => '<p>زورونا:</p><div class="qalam-branches-embed" data-qalam-branches="جدة"></div>']);

    $this->get('/contact')->assertOk()->assertSee('فرع التحلية')->assertDontSee('فرع العليا')->assertSee('كل الفروع')->assertDontSee('data-qalam-branches', false);
});

it('lets editors add branches with their hours', function () {
    $admin = User::factory()->role('admin')->create();
    $this->actingAs($admin)->get('/admin/qalam-branches')->assertOk()->assertSee('فرع العليا')->assertSee('مفتوح الآن · 24 ساعة');
    $this->actingAs($admin)->get('/admin/qalam-branches/create')->assertOk()->assertSee('أوقات العمل');

    Livewire::test(CreateBranch::class)
        ->fillForm(['name' => 'فرع النخيل', 'city' => 'الرياض', 'phone' => '0500000000', 'hours.sun.open' => true, 'hours.sun.from' => '08:30', 'hours.sun.to' => '17:00'])
        ->callAction(\Filament\Actions\Testing\TestAction::make('same_hours')->schemaComponent('hours-section', schema: 'form'))
        ->call('create')->assertHasNoFormErrors();

    $branch = Branch::query()->where('name', 'فرع النخيل')->first();
    expect($branch->hours['sun'])->toMatchArray(['open' => true, 'from' => '08:30', 'to' => '17:00'])
        ->and($branch->hours['fri'])->toMatchArray(['open' => true, 'from' => '08:30', 'to' => '17:00'])
        ->and($branch->phone)->toBe('0500000000');

    Livewire::test(CreateBranch::class)->fillForm(['name' => '', 'city' => '', 'lat' => 120])->call('create')->assertHasFormErrors(['name' => 'required', 'city' => 'required', 'lat']);

    expect($this->actingAs(User::factory()->role('author')->create())->get('/admin/qalam-branches')->status())->toBeIn([302, 403]);
});

it('serves the branch pages in English', function () {
    app(Settings::class)->set('general.default_locale', 'ar');
    app(Settings::class)->set('languages.enabled', ['ar', 'en']);

    $this->get('/en/branches')->assertOk()->assertSee('Our branches')->assertSee('Open now · 24 hours');
    $this->get('/en/branches/'.$this->olaya->slug)->assertOk()->assertSee('Opening hours')->assertSee('Saturday');
    $this->get('/en/branches/'.$this->closed->slug)->assertNotFound();
    $this->get('/sitemap.xml')->assertOk()
        ->assertSee('<loc>'.e(url('/en/branches')).'</loc>', false)
        ->assertSee('<loc>'.e($this->olaya->url('en')).'</loc>', false)
        ->assertSee('<xhtml:link rel="alternate" hreflang="en" href="'.e($this->olaya->url('en')).'"/>', false)
        ->assertSee('<xhtml:link rel="alternate" hreflang="ar" href="'.e(str_replace('/en/', '/', $this->olaya->url('en'))).'"/>', false);
});
