<?php

namespace QalamSections\Blocks;

use App\Core\Content\BlockCategory;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use QalamSections\Icons;
use QalamSections\Section;

class TeamBlock extends SectionBlock
{
    public const MAX_MEMBERS = 12;

    public const TEXT = ['heading' => 160, 'intro' => 400];

    public const LINKS = ['website' => 'globe', 'x' => 'x', 'linkedin' => 'linkedin', 'email' => 'mail'];

    public static function name(): string
    {
        return 'team';
    }

    public static function category(): string
    {
        return BlockCategory::SOCIAL_PROOF;
    }

    protected static function fields(): array
    {
        $web = fn (string $name) => TextInput::make($name)->label(static::t('networks.'.$name))->maxLength(300)
            ->extraInputAttributes(['dir' => 'ltr'])->placeholder('https://')->rule('nullable')->rule('regex:#^https?://[^\s<>"\'`]+$#i');

        return [
            TextInput::make('heading')->label(static::t('heading'))->maxLength(160),
            Textarea::make('intro')->label(static::t('intro'))->rows(2)->maxLength(400),
            Radio::make('columns')->label(static::t('columns'))->options([2 => '2', 3 => '3', 4 => '4'])->default(3)->inline(),
            Repeater::make('members')->label(static::t('team_members'))->required()->minItems(1)->maxItems(self::MAX_MEMBERS)->columns(2)->reorderableWithButtons()->cloneable()->collapsible()
                ->itemLabel(fn (array $state) => $state['name'] ?? null)
                ->schema([
                    static::upload('photo')->label(static::t('photo'))->helperText(static::t('photo_help'))->columnSpanFull(),
                    TextInput::make('name')->label(static::t('person_name'))->required()->maxLength(80),
                    TextInput::make('role')->label(static::t('person_role'))->maxLength(80),
                    Textarea::make('bio')->label(static::t('team_bio'))->rows(2)->maxLength(300)->columnSpanFull(),
                    $web('website'),
                    $web('x'),
                    $web('linkedin'),
                    TextInput::make('email')->label(static::t('networks.email'))->email()->maxLength(160)->extraInputAttributes(['dir' => 'ltr']),
                ]),
        ];
    }

    public static function members(array $c): array
    {
        $members = [];

        foreach (array_slice(array_values((array) ($c['members'] ?? [])), 0, self::MAX_MEMBERS) as $member) {
            $name = is_array($member) ? Section::str($member['name'] ?? null, 80) : '';

            if ($name === '') {
                continue;
            }

            $links = [];

            foreach (self::LINKS as $key => $icon) {
                $url = $key === 'email' ? SocialBlock::href('email', $member[$key] ?? null) : Section::webUrl(Section::str($member[$key] ?? null, 300));

                if ($url !== null) {
                    $links[] = ['url' => $url, 'icon' => Icons::svg($icon), 'label' => Section::label('networks.'.$key), 'external' => $key !== 'email'];
                }
            }

            $members[] = [
                'name' => $name,
                'role' => Section::str($member['role'] ?? null, 80),
                'bio' => Section::str($member['bio'] ?? null, 300),
                'photo' => Section::image(Section::path($member['photo'] ?? null)),
                'initials' => Section::initials($name),
                'links' => $links,
            ];
        }

        return $members;
    }
}
