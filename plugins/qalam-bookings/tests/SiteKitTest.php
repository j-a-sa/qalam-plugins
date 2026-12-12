<?php

use App\Kits\SiteKits;
use App\Models\Menu;
use App\Models\Post;
use Illuminate\Foundation\Testing\RefreshDatabase;
use QalamBookings\Models\Service;
use Tests\TestCase;

pest()->extend(TestCase::class)->use(RefreshDatabase::class);

it('turns a site into a clinic with the clinic kit', function () {
    $result = app(SiteKits::class)->apply('clinic');

    expect($result['theme'])->toBe('qalam-shifa')
        ->and($result['samples']['qalam-bookings'])->toBe(4)
        ->and(Service::query()->where('slug', 'dental-cleaning')->firstOrFail()->only(['duration', 'buffer', 'price_amount']))->toBe(['duration' => 45, 'buffer' => 15, 'price_amount' => 25000])
        ->and(Menu::query()->where('location', 'primary')->where('locale', 'ar')->firstOrFail()->items()->where('url', '/book')->value('label'))->toBe('احجز موعداً');

    $this->get('/')->assertOk()->assertSee('صحتك أولاً، احجز موعدك أونلاين')->assertSee('هل تقبلون التأمين الطبي؟');
    $this->get('/book')->assertOk()->assertSee('تنظيف الأسنان');

    $contact = Post::query()->where('type', Post::TYPE_PAGE)->where('slug', 'contact')->firstOrFail();
    $this->get('/contact')->assertOk()->assertSee('data-qalam-form', false);

    expect(Menu::query()->where('location', 'primary')->where('locale', 'ar')->firstOrFail()->items()->where('target_id', $contact->id)->exists())->toBeTrue();
});
