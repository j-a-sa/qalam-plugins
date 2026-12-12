<?php

namespace QalamAiAssistant\Agent;

use App\Models\Category;
use App\Models\Menu;
use App\Models\MenuItem;
use App\Models\Post;
use App\Models\Tag;
use App\Models\User;
use App\Support\Locales;
use Illuminate\Support\Facades\DB;

/**
 * Menu changes the agent may propose: add, rename, move and remove top-level items of the menu at an
 * existing menu location. Labels, link targets and URLs follow the rules of the menu editor.
 */
final class MenuTools
{
    public const MAX_OPERATIONS = 20;

    public const MAX_ITEMS = 30;

    private const URL = '#^(https?://|/(?!/)|\#|mailto:|tel:)#i';

    public function __construct(private readonly User $user) {}

    public function list(): array
    {
        $this->authorize();

        $menus = Menu::query()->whereIn('location', Menu::LOCATIONS)->orderBy('location')->orderBy('locale')->get();

        return [
            'locations' => Menu::LOCATIONS,
            'languages' => array_keys((array) config('qalam.locales')),
            'menus' => $menus->map(fn (Menu $menu) => [
                'location' => $menu->location,
                'locale' => $menu->locale,
                'name' => $menu->name,
                'items' => $this->roots($menu)->values()->map(fn (MenuItem $item, int $i) => [
                    'item_id' => $item->id,
                    'position' => $i + 1,
                    'label' => $item->displayLabel(),
                    'type' => $item->type,
                    'target_id' => $item->target_id,
                    'url' => $item->type === 'custom' ? $item->url : null,
                    'sub_items' => $item->children()->count(),
                ])->all(),
            ])->all(),
        ];
    }

    public function plan(array $input): array
    {
        $this->authorize();

        $location = is_string($input['location'] ?? null) ? $input['location'] : '';
        $locale = is_string($input['locale'] ?? null) && $input['locale'] !== '' ? $input['locale'] : Locales::default();
        $operations = array_values(array_filter(is_array($input['operations'] ?? null) ? $input['operations'] : [], 'is_array'));

        if (! in_array($location, Menu::LOCATIONS, true)) {
            throw new ToolError('Unknown menu location. Use one of: '.implode(', ', Menu::LOCATIONS).'.');
        }

        if (! Locales::exists($locale)) {
            throw new ToolError('Unknown language. Use one of: '.implode(', ', array_keys((array) config('qalam.locales'))).'.');
        }

        if ($operations === [] || count($operations) > self::MAX_OPERATIONS) {
            throw new ToolError('Give 1 to '.self::MAX_OPERATIONS.' operations.');
        }

        $menu = Menu::query()->where('location', $location)->where('locale', $locale)->first();
        $items = $menu ? $this->roots($menu)->map(fn (MenuItem $item) => ['id' => $item->id, 'label' => $item->displayLabel(), 'to' => $this->destination($item->type, (int) $item->target_id, (string) $item->url), 'data' => null])->values()->all() : [];
        $before = self::numbered($items);

        foreach ($operations as $operation) {
            $items = $this->apply($items, $operation);
        }

        if (count($items) > self::MAX_ITEMS) {
            throw new ToolError('A menu may have at most '.self::MAX_ITEMS.' top-level items.');
        }

        $after = self::numbered($items);

        if ($before === $after) {
            throw new ToolError('These operations do not change the menu.');
        }

        $name = __('content.menus.locations.'.$location).' ('.$locale.')';

        return [
            'preview' => ['target' => __('qalam-ai-assistant::messages.agent_targets.menu', ['menu' => $name]), 'changes' => [
                ['field' => 'menu_items', 'before' => $before, 'after' => $after],
            ]],
            'subject' => $menu ? 'menu:'.$menu->id : 'menu',
            'run' => fn () => $this->run($location, $locale, $menu?->id, $items, $name),
        ];
    }

    /** Removes the items a change added, each only while it is as the change left it. Returns true when something was skipped. */
    public function revert(array $undo): bool
    {
        if (! $this->user->can('menus.manage')) {
            return true;
        }

        $menu = Menu::query()->find((int) ($undo['menu_id'] ?? 0));
        $skipped = false;

        foreach ((array) ($undo['added'] ?? []) as $added) {
            $item = MenuItem::query()->find((int) ($added['id'] ?? 0));

            if (! $item) {
                continue;
            }

            if (self::fingerprint($item) !== ($added['print'] ?? null) || $item->children()->exists()) {
                $skipped = true;

                continue;
            }

            $item->delete();
        }

        if ($menu && ! empty($undo['created']) && ! $menu->items()->exists()) {
            $menu->delete();
        }

        return $skipped;
    }

    private function run(string $location, string $locale, ?int $menuId, array $items, string $name): array
    {
        $this->authorize();

        return DB::transaction(function () use ($location, $locale, $menuId, $items, $name) {
            $menu = Menu::query()->where('location', $location)->where('locale', $locale)->first();
            $created = false;

            if ($menu === null) {
                $menu = Menu::query()->create(['name' => mb_substr($name, 0, 120), 'location' => $location, 'locale' => $locale]);
                $created = true;
            } elseif ($menu->id !== $menuId) {
                throw new ToolError('The menu changed since this was proposed. Read it again with list_menus.');
            }

            $existing = $this->roots($menu)->keyBy('id');
            $keep = array_filter(array_column($items, 'id'));

            if (array_diff($keep, $existing->keys()->all()) !== []) {
                throw new ToolError('The menu changed since this was proposed. Read it again with list_menus.');
            }

            $existing->except($keep)->each(fn (MenuItem $item) => $item->delete());
            $added = [];

            foreach ($items as $i => $item) {
                if ($item['id'] !== null) {
                    $existing[$item['id']]->update(array_filter(['sort' => $i + 1, 'label' => $item['data']['label'] ?? null], fn ($value) => $value !== null));

                    continue;
                }

                $row = $menu->items()->create(['sort' => $i + 1, 'parent_id' => null] + $item['data']);
                $added[] = ['id' => $row->id, 'print' => self::fingerprint($row)];
            }

            return [
                'result' => ['menu_id' => $menu->id, 'items' => array_column($items, 'label')],
                'undo' => ['kind' => 'menu', 'menu_id' => $menu->id, 'created' => $created, 'added' => $added, 'label' => $name],
                'subject' => 'menu:'.$menu->id,
            ];
        });
    }

    private function apply(array $items, array $operation): array
    {
        $action = is_string($operation['action'] ?? null) ? $operation['action'] : '';

        if ($action === 'add') {
            $data = $this->newItem($operation);
            array_splice($items, self::position($operation['position'] ?? null, count($items) + 1), 0, [['id' => null, 'label' => $data['display'], 'to' => $data['to'], 'data' => array_diff_key($data, ['display' => 1, 'to' => 1])]]);

            return $items;
        }

        $id = is_numeric($operation['item_id'] ?? null) ? (int) $operation['item_id'] : 0;
        $index = array_search($id, array_column($items, 'id'), true);

        if ($id < 1 || $index === false) {
            throw new ToolError('Unknown item_id '.$id.' in this menu. Use list_menus.');
        }

        if ($action === 'remove') {
            array_splice($items, $index, 1);

            return $items;
        }

        if ($action === 'rename') {
            $label = self::label($operation['label'] ?? null);

            if ($label === '') {
                throw new ToolError('rename needs a label.');
            }

            $items[$index]['label'] = $label;
            $items[$index]['data'] = ['label' => $label];

            return $items;
        }

        if ($action === 'move') {
            $moved = array_splice($items, $index, 1);
            array_splice($items, self::position($operation['position'] ?? null, count($items) + 1), 0, $moved);

            return $items;
        }

        throw new ToolError('Unknown action. Use add, rename, move or remove.');
    }

    private function newItem(array $operation): array
    {
        $type = is_string($operation['type'] ?? null) ? $operation['type'] : 'custom';
        $label = self::label($operation['label'] ?? null);
        $newTab = ($operation['open_new_tab'] ?? false) === true;

        if (! in_array($type, MenuItem::TYPES, true)) {
            throw new ToolError('Unknown item type. Use one of: '.implode(', ', MenuItem::TYPES).'.');
        }

        if ($type === 'custom') {
            $url = is_string($operation['url'] ?? null) ? trim($operation['url']) : '';

            if ($label === '' || $url === '' || mb_strlen($url) > 2048 || preg_match('/[\s<>"\'`\\\\\x00-\x1F\x7F]/u', $url) || ! preg_match(self::URL, $url)) {
                throw new ToolError('A custom link needs a label and a URL that starts with https://, http://, /, #, mailto: or tel:, with no spaces, quotes or backslashes.');
            }

            return ['type' => 'custom', 'target_id' => null, 'label' => $label, 'url' => $url, 'open_new_tab' => $newTab, 'display' => $label, 'to' => $url];
        }

        $id = is_numeric($operation['target_id'] ?? null) ? (int) $operation['target_id'] : 0;
        $target = self::target($type, $id);

        if (! $target) {
            throw new ToolError("No {$type} with ID {$id}.");
        }

        return ['type' => $type, 'target_id' => $id, 'label' => $label !== '' ? $label : null, 'url' => null, 'open_new_tab' => $newTab, 'display' => $label !== '' ? $label : (string) ($target->title ?? $target->name), 'to' => $this->destination($type, $id, '')];
    }

    private static function target(string $type, int $id): Post|Category|Tag|null
    {
        return match ($type) {
            'post' => Post::query()->where('type', Post::TYPE_POST)->find($id),
            'page' => Post::query()->where('type', Post::TYPE_PAGE)->find($id),
            'category' => Category::query()->find($id),
            'tag' => Tag::query()->find($id),
            default => null,
        };
    }

    /** Where an item leads, as the approval card shows it: the URL of a custom link, or the kind, name and ID of the content it points at. */
    private function destination(string $type, int $id, string $url): string
    {
        if ($type === 'custom') {
            return $url;
        }

        $target = self::target($type, $id);

        return __('content.menus.types.'.$type).': '.($target ? (string) ($target->title ?? $target->name) : '?').' (#'.$id.')';
    }

    private function roots(Menu $menu)
    {
        return $menu->items()->whereNull('parent_id')->orderBy('sort')->orderBy('id')->get();
    }

    private static function fingerprint(MenuItem $item): string
    {
        return md5((string) json_encode([$item->type, (int) $item->target_id, (string) $item->label, (string) $item->url, (bool) $item->open_new_tab, (int) $item->parent_id]));
    }

    private static function label(mixed $value): string
    {
        return is_string($value) ? mb_substr(trim((string) preg_replace('/\s+/u', ' ', strip_tags($value))), 0, 255) : '';
    }

    private static function position(mixed $value, int $max): int
    {
        return is_numeric($value) ? max(1, min($max, (int) $value)) - 1 : $max - 1;
    }

    private static function numbered(array $items): ?string
    {
        return $items === [] ? null : implode("\n", array_map(fn (array $item, int $i) => ($i + 1).'. '.$item['label'].' → '.$item['to'], $items, array_keys($items)));
    }

    private function authorize(): void
    {
        if (! $this->user->can('menus.manage')) {
            throw new ToolError('You may not change the menus.');
        }
    }
}
