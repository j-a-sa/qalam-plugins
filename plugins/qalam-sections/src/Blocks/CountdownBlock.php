<?php

namespace QalamSections\Blocks;

use App\Core\Content\BlockCategory;
use App\Core\Arabic\ArabicText;
use App\Core\Dates\QalamDate;
use Carbon\Carbon;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Utilities\Get;
use QalamSections\Section;
use Throwable;

/**
 * A countdown to a date and time in the site's time zone. Saved as a placeholder and built when
 * the page is viewed, so the remaining time and the expiry are right without JavaScript.
 */
class CountdownBlock extends SectionBlock
{
    public const PLACEHOLDER = 'data-qalam-section-countdown';

    public const UNITS = ['d' => 'days', 'h' => 'hours', 'm' => 'minutes', 's' => 'seconds'];

    private const KEYS = ['heading', 'text', 'target', 'expired', 'expired_text', 'button_label', 'button_url', 'background', 'tone', 'full_width', 'anchor', 'spacing_top', 'spacing_bottom', 'hide_mobile', 'hide_tablet', 'hide_desktop', 'css_class', ...\QalamSections\Style::KEYS];

    public static function name(): string
    {
        return 'countdown';
    }

    public static function category(): string
    {
        return BlockCategory::MARKETING;
    }

    protected static function fields(): array
    {
        return [
            TextInput::make('heading')->label(static::t('heading'))->maxLength(160),
            Textarea::make('text')->label(static::t('text'))->rows(2)->maxLength(400),
            DateTimePicker::make('target')->label(static::t('countdown_target'))->helperText(static::t('countdown_target_help'))->required()->seconds(false)->native(false),
            Radio::make('expired')->label(static::t('countdown_expired'))
                ->options(['message' => static::t('countdown_expired_message'), 'hide' => static::t('countdown_expired_hide')])
                ->default('message')->inline()->live(),
            Textarea::make('expired_text')->label(static::t('countdown_expired_text'))->rows(2)->maxLength(400)
                ->visible(fn (Get $get) => $get('expired') !== 'hide'),
            Grid::make(2)->schema(static::link('button')),
        ];
    }

    public static function toHtml(array $config, array $data): string
    {
        if (static::target($config) === null) {
            return '';
        }

        $settings = array_intersect_key($config, array_flip(self::KEYS));

        return '<div '.self::PLACEHOLDER.'="'.base64_encode((string) json_encode($settings, JSON_UNESCAPED_UNICODE)).'" hidden></div>';
    }

    public static function toPreviewHtml(array $config): string
    {
        return Section::styles().static::countdown($config);
    }

    /** Replaces countdown placeholders with the countdown as it stands now. */
    public static function expand(string $html): string
    {
        if (! str_contains($html, self::PLACEHOLDER)) {
            return $html;
        }

        return (string) preg_replace_callback('~<div '.self::PLACEHOLDER.'="([A-Za-z0-9+/=]*)"[^>]*></div>~', function (array $m) {
            $config = json_decode((string) base64_decode($m[1], true), true);

            return is_array($config) ? static::countdown($config) : '';
        }, $html);
    }

    public static function countdown(array $config, ?int $now = null): string
    {
        $target = static::target($config);

        if ($target === null) {
            return '';
        }

        $left = max(0, $target - ($now ?? time()));
        $hide = ($config['expired'] ?? 'message') === 'hide';

        if ($left === 0 && $hide) {
            return '';
        }

        return Section::render(static::name(), ['_id' => static::name()] + $config + [
            '_target' => $target,
            '_left' => $left,
            '_hide' => $hide,
            '_parts' => static::parts($left),
            '_arabic' => static::arabicDigits(),
        ]);
    }

    /** Unix time of the target, read in the site's time zone. */
    public static function target(array $config): ?int
    {
        $value = $config['target'] ?? null;

        if (! is_string($value) || trim($value) === '') {
            return null;
        }

        try {
            return Carbon::parse($value, app(QalamDate::class)->settings()->timezone)->getTimestamp();
        } catch (Throwable) {
            return null;
        }
    }

    /** @return array{d: string, h: string, m: string, s: string} */
    public static function parts(int $left): array
    {
        return [
            'd' => (string) intdiv($left, 86400),
            'h' => sprintf('%02d', intdiv($left % 86400, 3600)),
            'm' => sprintf('%02d', intdiv($left % 3600, 60)),
            's' => sprintf('%02d', $left % 60),
        ];
    }

    public static function arabicDigits(): bool
    {
        return app(QalamDate::class)->settings()->numerals === 'arabic';
    }

    public static function digits(string $value, bool $arabic): string
    {
        return $arabic ? ArabicText::toArabicDigits($value) : $value;
    }
}
