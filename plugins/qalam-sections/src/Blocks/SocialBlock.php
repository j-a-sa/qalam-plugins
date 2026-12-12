<?php

namespace QalamSections\Blocks;

use App\Core\Content\BlockCategory;
use Closure;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Utilities\Get;
use QalamSections\Icons;
use QalamSections\Section;

class SocialBlock extends SectionBlock
{
    public const MAX_LINKS = 12;

    public const TEXT = ['heading' => 160];

    public const NETWORKS = [
        'x' => 'x',
        'instagram' => 'instagram',
        'facebook' => 'facebook',
        'linkedin' => 'linkedin',
        'youtube' => 'youtube',
        'tiktok' => 'tiktok',
        'snapchat' => 'snapchat',
        'whatsapp' => 'whatsapp',
        'telegram' => 'telegram',
        'email' => 'mail',
        'phone' => 'phone',
    ];

    public static function name(): string
    {
        return 'social';
    }

    public static function category(): string
    {
        return BlockCategory::SOCIAL_PROOF;
    }

    protected static function fields(): array
    {
        return [
            TextInput::make('heading')->label(static::t('heading'))->maxLength(160),
            Grid::make(2)->schema([
                Radio::make('align')->label(static::t('align'))->options(['start' => static::t('start'), 'center' => static::t('center'), 'end' => static::t('end')])->default('center')->inline(),
                Toggle::make('new_tab')->label(static::t('new_tab'))->default(true)->inline(false),
            ]),
            Repeater::make('links')->label(static::t('social_links'))->required()->minItems(1)->maxItems(self::MAX_LINKS)->columns(3)->reorderableWithButtons()->cloneable()
                ->itemLabel(fn (array $state) => isset(self::NETWORKS[$state['network'] ?? '']) ? static::t('networks.'.$state['network']) : null)
                ->schema([
                    Select::make('network')->label(static::t('social_network'))->options(fn () => static::networkOptions())->required()->in(array_keys(self::NETWORKS)),
                    TextInput::make('value')->label(static::t('social_value'))->helperText(static::t('social_value_help'))->required()->maxLength(300)
                        ->extraInputAttributes(['dir' => 'ltr'])->columnSpan(2)
                        ->rule(static fn (Get $get): Closure => function (string $attribute, mixed $value, Closure $fail) use ($get): void {
                            if (self::href($get('network'), $value) === null) {
                                $fail(__('qalam-sections::messages.social_invalid'));
                            }
                        }),
                ]),
        ];
    }

    public static function networkOptions(): array
    {
        return array_combine(array_keys(self::NETWORKS), array_map(fn (string $network) => static::t('networks.'.$network), array_keys(self::NETWORKS)));
    }

    public static function href(mixed $network, mixed $value): ?string
    {
        $value = Section::str($value, 300);

        if (! is_string($network) || ! isset(self::NETWORKS[$network]) || $value === '') {
            return null;
        }

        if ($network === 'email') {
            $address = (string) preg_replace('/^mailto:/i', '', $value);

            return filter_var($address, FILTER_VALIDATE_EMAIL) && ! preg_match('/[?&<>"\'\s]/', $address) ? 'mailto:'.$address : null;
        }

        if ($network === 'phone' || ($network === 'whatsapp' && ! preg_match('#^https?://#i', $value))) {
            $number = (string) preg_replace('/^tel:/i', '', $value);

            if (! preg_match('/^\+?[0-9][0-9\s().-]{3,24}$/', $number)) {
                return null;
            }

            $digits = (string) preg_replace('/\D+/', '', $number);

            if (strlen($digits) < 5 || strlen($digits) > 15) {
                return null;
            }

            return $network === 'whatsapp' ? 'https://wa.me/'.$digits : 'tel:'.(str_starts_with($number, '+') ? '+' : '').$digits;
        }

        return Section::webUrl($value);
    }

    public static function links(array $c): array
    {
        $links = [];
        $newTab = ! array_key_exists('new_tab', $c) || ! empty($c['new_tab']);

        foreach (array_slice(array_values((array) ($c['links'] ?? [])), 0, self::MAX_LINKS) as $link) {
            $network = is_array($link) ? ($link['network'] ?? null) : null;
            $url = is_array($link) ? self::href($network, $link['value'] ?? null) : null;

            if ($url !== null) {
                $links[] = [
                    'url' => $url,
                    'icon' => Icons::svg(self::NETWORKS[$network]),
                    'label' => Section::label('networks.'.$network),
                    'external' => $newTab && str_starts_with($url, 'http'),
                ];
            }
        }

        return $links;
    }
}
