<?php

use App\Core\Settings\Settings;
use App\Models\Post;
use App\Plugins\PluginManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use QalamPrayerTimes\Calculator;
use Tests\TestCase;

pest()->extend(TestCase::class)->use(RefreshDatabase::class);

beforeEach(function () {
    expect(app(PluginManager::class)->activate('qalam-prayer-times'))->toBe([]);
});

it('calculates Umm al-Qura times for Riyadh within two minutes of the official calendar', function () {
    $times = (new Calculator(24.7136, 46.6753))->times(new DateTimeImmutable('2026-11-24', new DateTimeZone('Asia/Riyadh')));
    $official = ['fajr' => '04:54', 'sunrise' => '06:16', 'dhuhr' => '11:40', 'asr' => '14:43', 'maghrib' => '17:03', 'isha' => '18:33'];

    foreach ($official as $prayer => $expected) {
        $diff = abs(strtotime('2026-11-24 '.$times[$prayer]->format('H:i')) - strtotime('2026-11-24 '.$expected)) / 60;
        expect($diff)->toBeLessThanOrEqual(2, $prayer);
    }
});

it('moves Isha to two hours after Maghrib in Ramadan', function () {
    $c = new Calculator(24.7136, 46.6753);
    $ramadan = $c->times(new DateTimeImmutable('2027-02-20', new DateTimeZone('Asia/Riyadh')));
    $normal = $c->times(new DateTimeImmutable('2026-11-24', new DateTimeZone('Asia/Riyadh')));

    expect(($ramadan['isha']->getTimestamp() - $ramadan['maghrib']->getTimestamp()) / 60)->toBe(120)
        ->and(($normal['isha']->getTimestamp() - $normal['maghrib']->getTimestamp()) / 60)->toBe(90);
});

it('serves today\'s times with Hijri date, offsets and Arabic numerals', function () {
    app(Settings::class)->set('plugin.qalam-prayer-times', ['numerals' => 'arabic', 'offset_dhuhr' => 3]);

    $json = $this->getJson('/qalam-prayer-times/today?city=jeddah&lang=ar')->assertOk()->json();

    expect($json['city'])->toBe('جدة')
        ->and($json['prayers'])->toHaveCount(6)
        ->and($json['prayers'][2]['name'])->toBe('الظهر')
        ->and($json['prayers'][2]['time'])->toMatch('/^[٠-٩]{2}:[٠-٩]{2}$/u')
        ->and($json['hijri'])->toContain('هـ');

    $base = (new Calculator(21.4858, 39.1925))->times(new DateTimeImmutable('now', new DateTimeZone('Asia/Riyadh')))['dhuhr'];
    expect(strtotime($json['prayers'][2]['iso']) - $base->getTimestamp())->toBe(180);

    expect($this->getJson('/qalam-prayer-times/today?city=unknown')->json('city_key'))->toBe('riyadh');
});

it('embeds the widget from the editor and in the footer bar', function () {
    app(Settings::class)->set('plugin.qalam-prayer-times', ['footer_bar' => true]);
    $post = Post::factory()->published()->create([
        'content' => ['type' => 'doc', 'content' => [['type' => 'customBlock', 'attrs' => ['id' => 'qalam-prayer-times', 'config' => ['city' => 'makkah']]]]],
    ]);

    $html = $this->get('/blog/'.$post->slug)->assertOk()->getContent();

    expect($html)->toContain('data-city="makkah"')
        ->toContain('qp-bar')
        ->toContain('/qalam-prayer-times/today');
});

it('gives tomorrow\'s Fajr so the countdown continues after Isha', function () {
    $json = $this->getJson('/qalam-prayer-times/today?city=riyadh&lang=ar')->assertOk()->json();

    expect(strtotime($json['next_fajr']))->toBeGreaterThan(strtotime($json['prayers'][5]['iso']))
        ->and(strtotime($json['next_fajr']) - strtotime($json['prayers'][0]['iso']))->toBeGreaterThan(23 * 3600)->toBeLessThan(25 * 3600);
});
