<?php

namespace QalamAiAssistant\Agent;

use App\Core\Dates\DateSettings;
use App\Core\Settings\Settings;
use App\Filament\Pages\SiteSettings;
use App\Http\Controllers\FrontendController;
use App\Models\Post;
use App\Models\User;
use App\Plugins\PluginManager;
use App\Themes\Theme;
use App\Themes\ThemeManager;

/**
 * The site settings the agent may read and propose to change. ALLOWED is the whole list: a key that
 * is not in it is refused whatever the model or the content it read says. Values are checked with the
 * rules of the settings pages (Settings, Appearance > Theme, Header and footer), and every change
 * checks the acting user's permission again when it runs.
 */
final class SettingsTools
{
    public const COMMENTS = 'qalam-comments';

    public const SITE_PARTS = 'qalam-sections.site';

    public const ALLOWED = [
        'general.site_title',
        'general.tagline',
        'general.default_locale',
        'datetime.timezone',
        'datetime.calendar',
        'datetime.preset',
        'datetime.custom_format',
        'datetime.time_format',
        'datetime.numerals',
        'reading.posts_per_page',
        'reading.front_page',
        'reading.front_page_id',
        'reading.posts_page_id',
        'seo.meta_description',
        'comments.on_posts',
        'comments.on_pages',
    ];

    private const CUSTOM_FORMAT = '/^[dDMLyYEecGahHkKmsS\s\/\-.,:،\'"]+\z/u';

    private const COLOR = '/^#[0-9a-fA-F]{3,8}\z/';

    private readonly Settings $settings;

    public function __construct(private readonly User $user)
    {
        $this->settings = app(Settings::class);
    }

    /** The settings, theme values and saved sections this user may see, with what each one accepts. */
    public function list(): array
    {
        if (! $this->user->can('settings.manage') && ! $this->user->can('themes.manage')) {
            throw new ToolError('You may not see the site settings.');
        }

        $result = [];

        if ($this->user->can('settings.manage')) {
            $result['settings'] = collect($this->keys())->map(fn (string $key) => [
                'key' => $key,
                'value' => $this->current($key),
                'allowed' => self::accepts($key),
            ])->values()->all();
            $result['languages'] = [
                'enabled' => \App\Support\Locales::enabled(),
                'note' => 'The site owner chooses the enabled languages in Settings, Languages tab. They cannot be changed here.',
            ];

            if (app(PluginManager::class)->isActive('qalam-sections') && class_exists(\QalamSections\Patterns\Pattern::class)) {
                $result['saved_sections'] = collect(\QalamSections\Patterns\Pattern::options())->map(fn ($name, $id) => ['id' => (int) $id, 'name' => (string) $name])->values()->all();
            }
        }

        if ($this->user->can('themes.manage')) {
            $themes = app(ThemeManager::class);
            $theme = $themes->active();
            $tokens = $themes->tokens($theme);
            $result['theme'] = [
                'name' => $theme->name(),
                'colors' => array_intersect_key((array) ($tokens['colors'] ?? []), array_flip(self::declared($theme, 'colors'))),
                'fonts' => array_intersect_key((array) ($tokens['fonts'] ?? []), array_flip(self::declared($theme, 'fonts'))),
                'allowed_fonts' => array_keys(ThemeManager::FONTS),
                'options' => collect($theme->customizerOptions())->map(fn (array $option, string $key) => [
                    'value' => $tokens['options'][$key] ?? null,
                    'allowed' => $option['type'] === 'toggle' ? [true, false] : array_map('strval', array_keys($option['choices'])),
                ])->all(),
                'note' => 'Colours are hex values such as #0f766e.',
            ];
        }

        $result['never_available'] = 'API keys and secrets, mail and SMTP, custom code, users, roles and permissions, the Qalam Market connection, security, backups, plugins, payments, shipping, maintenance and updates cannot be read or changed by the assistant.';

        return $result;
    }

    /**
     * @param  list<int>  $draftPages  draft pages of the admin's own site build that may become the front page
     */
    public function planSettings(array $input, array $draftPages = []): array
    {
        $this->authorize('settings.manage', 'change the site settings');

        $changes = is_array($input['changes'] ?? null) ? $input['changes'] : [];

        if ($changes === [] || count($changes) > count(self::ALLOWED)) {
            throw new ToolError('Give "changes": an object of setting key => new value. Allowed keys: '.implode(', ', $this->keys()).'.');
        }

        $refused = array_values(array_diff(array_map('strval', array_keys($changes)), $this->keys()));

        if ($refused !== []) {
            throw new ToolError('These settings cannot be changed by the assistant: '.implode(', ', array_map(fn (string $key) => mb_substr($key, 0, 60), $refused)).'. Allowed keys: '.implode(', ', $this->keys()).'.');
        }

        if (array_filter(array_keys($changes), fn ($key) => str_starts_with((string) $key, 'comments.')) !== []) {
            $this->authorize('plugins.manage', 'change plugin settings');
        }

        $clean = [];

        foreach ($changes as $key => $value) {
            $clean[(string) $key] = $this->validate((string) $key, $value, $draftPages);
        }

        $after = fn (string $key) => array_key_exists($key, $clean) ? $clean[$key] : $this->current($key);

        $touches = fn (string $group) => array_filter(array_keys($clean), fn (string $key) => str_starts_with($key, $group.'.')) !== [];

        if ($touches('reading') && $after('reading.front_page') === 'page' && ! $after('reading.front_page_id')) {
            throw new ToolError('reading.front_page "page" also needs reading.front_page_id.');
        }

        if ($touches('reading') && $after('reading.posts_page_id') && (int) $after('reading.posts_page_id') === (int) $after('reading.front_page_id')) {
            throw new ToolError('The posts page must be a different page from the front page.');
        }

        if ($touches('datetime') && $after('datetime.preset') === 'custom' && blank($after('datetime.custom_format'))) {
            throw new ToolError('datetime.preset "custom" also needs datetime.custom_format.');
        }

        $rows = [];
        $before = [];

        foreach ($clean as $key => $value) {
            $old = $this->current($key);

            if (self::same($old, $value)) {
                unset($clean[$key]);

                continue;
            }

            $before[$key] = $old;
            $rows[] = ['field' => $key, 'label' => self::label($key), 'before' => $this->display($key, $old), 'after' => $this->display($key, $value)];
        }

        if ($clean === []) {
            throw new ToolError('These settings already have these values.');
        }

        return [
            'preview' => ['target' => __('qalam-ai-assistant::messages.agent_targets.settings'), 'changes' => $rows],
            'subject' => 'settings',
            'run' => function () use ($clean, $before) {
                $this->authorize('settings.manage', 'change the site settings');
                $this->store($clean);

                return ['result' => ['changed' => $clean], 'undo' => ['kind' => 'settings', 'before' => $before, 'after' => $clean]];
            },
        ];
    }

    public function planTheme(array $input): array
    {
        $this->authorize('themes.manage', 'change the theme');

        $themes = app(ThemeManager::class);
        $theme = $themes->active();
        $tokens = $themes->tokens($theme);
        $stored = $themes->customizations($theme);
        $next = $stored;
        $rows = [];

        foreach (['colors', 'fonts', 'options'] as $group) {
            $values = $input[$group] ?? [];

            if (! is_array($values)) {
                throw new ToolError("\"{$group}\" must be an object of name => value.");
            }

            foreach ($values as $key => $value) {
                $key = (string) $key;
                $value = $this->themeValue($theme, $group, $key, $value);
                $old = $tokens[$group][$key] ?? null;

                if (self::same($old, $value)) {
                    continue;
                }

                $next[$group] = (is_array($next[$group] ?? null) ? $next[$group] : []);
                $next[$group][$key] = $value;
                $rows[] = ['field' => $group.'.'.$key, 'label' => self::themeLabel($theme, $group, $key), 'before' => self::scalar($old), 'after' => self::scalar($value)];
            }
        }

        if ($rows === []) {
            throw new ToolError('Give colors, fonts or options that differ from the current theme values. Use list_settings to see them.');
        }

        $key = 'theme.'.$theme->slug;

        return [
            'preview' => ['target' => __('qalam-ai-assistant::messages.agent_targets.theme', ['theme' => $theme->name()]), 'changes' => $rows],
            'subject' => 'theme:'.$theme->slug,
            'run' => function () use ($key, $stored, $next, $rows) {
                $this->authorize('themes.manage', 'change the theme');
                $this->settings->set($key, $next);

                return ['result' => ['theme_values_changed' => array_column($rows, 'field')], 'undo' => ['kind' => 'value', 'key' => $key, 'before' => $stored, 'after' => $next]];
            },
        ];
    }

    /** A saved section as the site header or footer for every language (Qalam Page Sections); only the site build offers this. */
    public function planSiteParts(array $input): array
    {
        $this->authorize('settings.manage', 'change the header and footer');

        if (! app(PluginManager::class)->isActive('qalam-sections') || ! class_exists(\QalamSections\Patterns\Pattern::class)) {
            throw new ToolError('Qalam Page Sections is not active.');
        }

        $options = \QalamSections\Patterns\Pattern::options();
        $stored = $this->settings->get(self::SITE_PARTS, []);
        $stored = is_array($stored) ? $stored : [];
        $next = $stored;
        $rows = [];

        foreach (['header', 'footer'] as $part) {
            if (! array_key_exists($part, $input) || $input[$part] === null) {
                continue;
            }

            $id = is_numeric($input[$part]) ? (int) $input[$part] : 0;

            if (! array_key_exists($id, $options)) {
                throw new ToolError("Unknown saved section for the {$part}.");
            }

            $old = (int) ($stored[$part]['all'] ?? 0);

            if ($old === $id) {
                continue;
            }

            $next[$part] = (is_array($next[$part] ?? null) ? $next[$part] : []);
            $next[$part]['all'] = $id;
            $rows[] = [
                'field' => 'site.'.$part,
                'label' => __('qalam-ai-assistant::messages.agent_fields.'.$part),
                'before' => $old > 0 ? (string) ($options[$old] ?? '#'.$old) : __('qalam-ai-assistant::messages.agent_theme_default'),
                'after' => (string) $options[$id],
            ];
        }

        if ($rows === []) {
            throw new ToolError('The header and footer already use these saved sections.');
        }

        return [
            'preview' => ['target' => __('qalam-ai-assistant::messages.agent_targets.site_parts'), 'changes' => $rows],
            'subject' => 'settings',
            'run' => function () use ($stored, $next, $rows) {
                $this->authorize('settings.manage', 'change the header and footer');
                $this->settings->set(self::SITE_PARTS, $next);

                return ['result' => ['changed' => array_column($rows, 'field')], 'undo' => ['kind' => 'value', 'key' => self::SITE_PARTS, 'before' => $stored, 'after' => $next]];
            },
        ];
    }

    /** Puts stored values back, each only while it still has the value the change gave it. Returns the labels it skipped. */
    public function revert(array $undo): array
    {
        $skipped = [];

        if (($undo['kind'] ?? '') === 'value') {
            $key = (string) ($undo['key'] ?? '');
            $permission = str_starts_with($key, 'theme.') ? 'themes.manage' : 'settings.manage';
            $label = str_starts_with($key, 'theme.') ? __('qalam-ai-assistant::messages.agent_targets.theme', ['theme' => substr($key, 6)]) : __('qalam-ai-assistant::messages.agent_targets.site_parts');

            if (! in_array($key, [self::SITE_PARTS, 'theme.'.app(ThemeManager::class)->active()->slug], true) || ! $this->user->can($permission) || ! self::same($this->settings->get($key, []), $undo['after'] ?? null)) {
                return [$label];
            }

            $this->settings->set($key, $undo['before'] ?? []);

            return [];
        }

        $restore = [];

        foreach ((array) ($undo['after'] ?? []) as $key => $value) {
            $key = (string) $key;
            $allowed = in_array($key, $this->keys(), true) && $this->user->can('settings.manage') && (! str_starts_with($key, 'comments.') || $this->user->can('plugins.manage'));

            if (! $allowed || ! self::same($this->current($key), $value)) {
                $skipped[] = self::label($key);

                continue;
            }

            $restore[$key] = $undo['before'][$key] ?? null;
        }

        if ($restore !== []) {
            $this->store($restore);
        }

        return $skipped;
    }

    /** @return list<string> the allowed keys that exist on this site */
    private function keys(): array
    {
        $comments = app(PluginManager::class)->isActive(self::COMMENTS);

        return array_values(array_filter(self::ALLOWED, fn (string $key) => $comments || ! str_starts_with($key, 'comments.')));
    }

    private function current(string $key): mixed
    {
        if (str_starts_with($key, 'comments.')) {
            return (bool) app(PluginManager::class)->instance(self::COMMENTS)?->setting(substr($key, 9), false);
        }

        [$group, $name] = explode('.', $key, 2);

        return $this->settings->get($key, SiteSettings::defaults()[$group][$name] ?? null);
    }

    private function store(array $values): void
    {
        $comments = [];

        foreach ($values as $key => $value) {
            if (str_starts_with($key, 'comments.')) {
                $comments[substr($key, 9)] = (bool) $value;
                unset($values[$key]);
            }
        }

        if ($values !== []) {
            $this->settings->setMany($values);
        }

        if ($comments !== []) {
            $stored = $this->settings->get('plugin.'.self::COMMENTS, []);
            $this->settings->set('plugin.'.self::COMMENTS, $comments + (is_array($stored) ? $stored : []));
        }
    }

    private function validate(string $key, mixed $value, array $draftPages): mixed
    {
        $fail = fn () => throw new ToolError("Invalid value for {$key}. Allowed: ".self::accepts($key));

        switch ($key) {
            case 'general.site_title':
            case 'general.tagline':
            case 'seo.meta_description':
                $max = ['general.site_title' => 120, 'general.tagline' => 255, 'seo.meta_description' => 320][$key];

                if ($value === null || $value === '') {
                    return $key === 'general.site_title' ? $fail() : null;
                }

                $text = is_string($value) ? trim($value) : $fail();

                if ($text === '') {
                    return $key === 'general.site_title' ? $fail() : null;
                }

                return mb_strlen($text) <= $max && ! preg_match('/[<>\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', $text) && mb_check_encoding($text, 'UTF-8') ? $text : $fail();

            case 'general.default_locale':
                return is_string($value) && array_key_exists($value, (array) config('qalam.locales')) ? $value : $fail();

            case 'datetime.timezone':
                return is_string($value) && in_array($value, timezone_identifiers_list(), true) ? $value : $fail();

            case 'datetime.calendar':
                return is_string($value) && in_array($value, DateSettings::CALENDARS, true) ? $value : $fail();

            case 'datetime.preset':
                return is_string($value) && array_key_exists($value, DateSettings::PRESETS) ? $value : $fail();

            case 'datetime.custom_format':
                if ($value === null || $value === '') {
                    return null;
                }

                return is_string($value) && mb_strlen($value) <= 60 && preg_match(self::CUSTOM_FORMAT, $value) ? $value : $fail();

            case 'datetime.time_format':
                return in_array((string) (is_scalar($value) ? $value : ''), ['12', '24'], true) ? (string) $value : $fail();

            case 'datetime.numerals':
                return is_string($value) && in_array($value, ['arabic', 'western'], true) ? $value : $fail();

            case 'reading.posts_per_page':
                return self::integer($value) !== null && self::integer($value) >= 1 && self::integer($value) <= FrontendController::MAX_PER_PAGE ? self::integer($value) : $fail();

            case 'reading.front_page':
                return is_string($value) && in_array($value, ['posts', 'page'], true) ? $value : $fail();

            case 'reading.front_page_id':
            case 'reading.posts_page_id':
                if ($value === null && $key === 'reading.posts_page_id') {
                    return null;
                }

                $id = self::integer($value) ?? $fail();
                $page = Post::query()->ofType(Post::TYPE_PAGE)->find($id);
                $usable = $page && ($page->status === Post::PUBLISHED || ($key === 'reading.front_page_id' && $page->status === Post::DRAFT && in_array($id, $draftPages, true)));

                return $usable ? $id : throw new ToolError("{$key} must be the ID of a published page.");

            case 'comments.on_posts':
            case 'comments.on_pages':
                return is_bool($value) ? $value : $fail();
        }

        return $fail();
    }

    private static function accepts(string $key): string
    {
        return match ($key) {
            'general.site_title' => 'text, 1 to 120 characters, no HTML',
            'general.tagline' => 'text up to 255 characters, no HTML, or null',
            'general.default_locale' => implode(' | ', array_keys((array) config('qalam.locales'))),
            'datetime.timezone' => 'an IANA time zone name such as Asia/Riyadh',
            'datetime.calendar' => implode(' | ', DateSettings::CALENDARS),
            'datetime.preset' => implode(' | ', array_keys(DateSettings::PRESETS)).' (custom needs datetime.custom_format)',
            'datetime.custom_format' => 'an ICU date pattern such as "d MMMM y", up to 60 characters, or null',
            'datetime.time_format' => '12 | 24',
            'datetime.numerals' => 'arabic | western',
            'reading.posts_per_page' => 'a whole number from 1 to '.FrontendController::MAX_PER_PAGE,
            'reading.front_page' => 'posts (latest posts) | page (needs reading.front_page_id)',
            'reading.front_page_id' => 'the ID of a published page',
            'reading.posts_page_id' => 'the ID of a published page other than the front page, or null',
            'seo.meta_description' => 'text up to 320 characters, no HTML, or null',
            default => 'true | false',
        };
    }

    public function themeValue(Theme $theme, string $group, string $key, mixed $value): mixed
    {
        if ($group === 'options') {
            $option = $theme->customizerOptions()[$key] ?? throw new ToolError("The active theme has no option \"".mb_substr($key, 0, 60).'".');

            if ($option['type'] === 'toggle') {
                return is_bool($value) ? $value : throw new ToolError("Option {$key} must be true or false.");
            }

            return is_scalar($value) && array_key_exists((string) $value, $option['choices'])
                ? (string) $value
                : throw new ToolError("Option {$key} must be one of: ".implode(', ', array_map('strval', array_keys($option['choices']))).'.');
        }

        if (! in_array($key, self::declared($theme, $group), true)) {
            throw new ToolError('The active theme has no '.($group === 'colors' ? 'colour' : 'font').' "'.mb_substr($key, 0, 60).'". Available: '.implode(', ', self::declared($theme, $group)).'.');
        }

        if ($group === 'colors') {
            return is_string($value) && preg_match(self::COLOR, $value) ? $value : throw new ToolError("Colour {$key} must be a hex value such as #0f766e.");
        }

        return is_string($value) && array_key_exists($value, ThemeManager::FONTS)
            ? $value
            : throw new ToolError("Font {$key} must be one of: ".implode(', ', array_keys(ThemeManager::FONTS)).'.');
    }

    /** @return list<string> the colour or font names the theme lets the customizer change */
    private static function declared(Theme $theme, string $group): array
    {
        $tokens = (array) ($theme->tokens()[$group] ?? []);

        return array_values(array_filter((array) ($theme->customizer()[$group] ?? []), fn ($key) => is_string($key) && array_key_exists($key, $tokens)));
    }

    private static function themeLabel(Theme $theme, string $group, string $key): string
    {
        if ($group === 'options') {
            $label = $theme->customizerOptions()[$key]['label'] ?? null;
            $label = is_array($label) ? ($label[app()->getLocale()] ?? $label['en'] ?? reset($label)) : $label;

            return is_string($label) && $label !== '' ? $label : $key;
        }

        $name = 'themes.'.($group === 'colors' ? 'color_names.' : 'font_names.').$key;

        return trans()->has($name) ? __($name) : $key;
    }

    private function display(string $key, mixed $value): ?string
    {
        if (in_array($key, ['reading.front_page_id', 'reading.posts_page_id'], true) && $value) {
            $page = Post::query()->find((int) $value, ['id', 'title', 'status']);

            return $page ? $page->title.' (#'.$page->id.')'.($page->status === Post::DRAFT ? ' — '.__('qalam-ai-assistant::messages.agent_draft_page') : '') : '#'.$value;
        }

        if ($key === 'reading.front_page' && is_string($value)) {
            return __('qalam-ai-assistant::messages.agent_front.'.$value);
        }

        return self::scalar($value);
    }

    private static function scalar(mixed $value): ?string
    {
        return match (true) {
            $value === null, $value === '' => null,
            is_bool($value) => __('qalam-ai-assistant::messages.'.($value ? 'agent_on' : 'agent_off')),
            is_scalar($value) => (string) $value,
            default => (string) json_encode($value, JSON_UNESCAPED_UNICODE),
        };
    }

    public static function label(string $key): string
    {
        $name = 'qalam-ai-assistant::messages.agent_settings.'.str_replace('.', '_', $key);

        return trans()->has($name) ? __($name) : $key;
    }

    private static function integer(mixed $value): ?int
    {
        return is_int($value) || (is_string($value) && preg_match('/^\d{1,9}\z/', $value)) ? (int) $value : null;
    }

    public static function same(mixed $a, mixed $b): bool
    {
        return json_encode(self::normalize($a)) === json_encode(self::normalize($b));
    }

    /** Values in one shape for comparing: keys sorted, whole numbers as numbers, empty as null. */
    public static function normalize(mixed $value): mixed
    {
        if (! is_array($value)) {
            return match (true) {
                $value === null, $value === '' => null,
                is_string($value) && preg_match('/^\d{1,9}\z/', $value) === 1 => (int) $value,
                is_int($value), is_float($value), is_bool($value) => $value,
                default => (string) $value,
            };
        }

        $value = array_map(fn ($item) => self::normalize($item), $value);

        if (! array_is_list($value)) {
            ksort($value);
        }

        return $value;
    }

    private function authorize(string $permission, string $what): void
    {
        if (! $this->user->can($permission)) {
            throw new ToolError("You may not {$what}.");
        }
    }
}
