<?php

namespace QalamPrayerTimes;

use App\Plugins\Hooks;
use App\Plugins\Plugin as BasePlugin;
use DateTimeImmutable;
use IntlDateFormatter;
use QalamPrayerTimes\Blocks\PrayerTimesBlock;

class Plugin extends BasePlugin
{
    public const PRAYERS = ['fajr', 'sunrise', 'dhuhr', 'asr', 'maghrib', 'isha'];

    public const PLACEHOLDER = '/<div[^>]*data-qalam-prayer="([a-z]*)"[^>]*><\/div>/';

    public function register(): void
    {
        Hooks::filter('content.blocks', function (string $html) {
            if (! str_contains($html, 'data-qalam-prayer=')) {
                return $html;
            }

            return (string) preg_replace_callback(self::PLACEHOLDER, fn (array $m) => $this->widget($m[1] ?: null, 'card'), $html);
        });

        Hooks::filter('theme.footer', fn (string $html) => $this->setting('footer_bar', false) ? $this->widget(null, 'bar').$html : $html, 5);
    }

    public function editorBlocks(): array
    {
        return [PrayerTimesBlock::class];
    }

    public function city(?string $key): string
    {
        $key = $key && isset(Cities::ALL[$key]) ? $key : (string) $this->setting('city', 'riyadh');

        return isset(Cities::ALL[$key]) ? $key : 'riyadh';
    }

    public function today(string $city, ?DateTimeImmutable $date = null): array
    {
        $info = Cities::ALL[$city];
        $timezone = 'Asia/Riyadh';
        $date ??= new DateTimeImmutable('now', new \DateTimeZone($timezone));
        $times = (new Calculator($info['lat'], $info['lng'], $timezone))->times($date);
        $locale = app()->getLocale() === 'en' ? 'en' : 'ar';
        $numerals = $this->setting('numerals', 'site') === 'site' ? (string) qalam_setting('datetime.numerals', 'western') : (string) $this->setting('numerals');

        $out = [];

        foreach (self::PRAYERS as $prayer) {
            $offset = $prayer === 'sunrise' ? 0 : (int) $this->setting('offset_'.$prayer, 0);
            $time = $times[$prayer]->modify(sprintf('%+d minutes', max(-30, min(30, $offset))));
            $out[] = [
                'key' => $prayer,
                'name' => __('qalam-prayer-times::messages.'.$prayer),
                'time' => $this->digits($time->format('H:i'), $numerals),
                'iso' => $time->format(DATE_ATOM),
            ];
        }

        $fajr = (new Calculator($info['lat'], $info['lng'], $timezone))->times($date->modify('+1 day'))['fajr']
            ->modify(sprintf('%+d minutes', max(-30, min(30, (int) $this->setting('offset_fajr', 0)))));

        return [
            'city' => $info[$locale],
            'next_fajr' => $fajr->format(DATE_ATOM),
            'city_key' => $city,
            'hijri' => $this->hijri($date, $locale, $numerals),
            'gregorian' => $this->digits($date->format('Y-m-d'), $numerals),
            'prayers' => $out,
        ];
    }

    public function widget(?string $city, string $layout): string
    {
        return view('qalam-prayer-times::widget', [
            'city' => $this->city($city),
            'layout' => $layout === 'bar' ? 'bar' : 'card',
            'endpoint' => route('qalam-prayer-times.today'),
            'cities' => Cities::options(app()->getLocale()),
            'dir' => qalam_dir(),
        ])->render();
    }

    private function hijri(DateTimeImmutable $date, string $locale, string $numerals): string
    {
        if (! class_exists(IntlDateFormatter::class)) {
            return '';
        }

        $formatter = new IntlDateFormatter(
            ($locale === 'ar' ? 'ar_SA' : 'en_US').'@calendar=islamic-umalqura;numbers='.($numerals === 'arabic' ? 'arab' : 'latn'),
            IntlDateFormatter::LONG,
            IntlDateFormatter::NONE,
            'Asia/Riyadh',
            IntlDateFormatter::TRADITIONAL,
        );

        return (string) $formatter->format($date);
    }

    private function digits(string $value, string $numerals): string
    {
        return $numerals === 'arabic' ? \App\Core\Arabic\ArabicText::toArabicDigits($value) : $value;
    }
}
