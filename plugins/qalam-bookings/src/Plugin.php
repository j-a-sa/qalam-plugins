<?php

namespace QalamBookings;

use App\Core\Privacy\PersonalData;
use App\Plugins\Hooks;
use App\Plugins\Plugin as BasePlugin;
use Illuminate\Console\Scheduling\Schedule;
use QalamBookings\Blocks\BookingBlock;
use QalamBookings\Filament\BookingSettingsPage;
use QalamBookings\Filament\Resources\Bookings\BookingResource;
use QalamBookings\Filament\Resources\Events\EventResource;
use QalamBookings\Filament\Resources\Services\ServiceResource;
use QalamBookings\Models\Booking;
use QalamBookings\Models\Event;
use QalamBookings\Models\Service;

class Plugin extends BasePlugin
{
    public function register(): void
    {
        Hooks::filter('privacy.personal_data', fn (array $sources) => $sources + [
            'qalam-bookings' => [
                'label' => fn () => __('qalam-bookings::messages.privacy_label'),
                'model' => Booking::class,
                'email' => 'email',
                'export' => ['title', 'name', 'phone', 'email', 'notes', 'status', 'starts_at', 'ends_at', 'created_at'],
                'erase' => PersonalData::DELETE,
            ],
        ]);

        Hooks::filter('customers.sources', fn (array $sources) => $sources + ['bookings' => true]);
        Hooks::filter('customers.records', fn (array $rows) => array_merge($rows, self::customerRows()));
        Hooks::filter('sitemap.urls', fn (array $urls) => array_merge($urls, $this->sitemap()));
        Hooks::filter('content.blocks', fn (string $html) => $this->expand($html));
    }

    public function adminResources(): array
    {
        return [BookingResource::class, ServiceResource::class, EventResource::class];
    }

    public function adminPages(): array
    {
        return [BookingSettingsPage::class];
    }

    public function editorBlocks(): array
    {
        return [BookingBlock::class];
    }

    public function schedule(Schedule $schedule): void
    {
        $schedule->call(fn () => Notifier::reminders())->everyFifteenMinutes()->name('qalam-bookings:reminders')->withoutOverlapping(60);
        $schedule->call(fn () => Expiry::run())->everyFifteenMinutes()->name('qalam-bookings:expire-pending')->withoutOverlapping(10);
    }

    public function sampleContent(array $items): array
    {
        $link = ['url' => '/'.Config::base(), 'labels' => ['ar' => 'احجز موعداً', 'en' => 'Book']];

        if ($items === [] || Service::query()->exists() || Event::query()->exists()) {
            return ['link' => $link];
        }

        $count = 0;

        foreach ($items as $i => $item) {
            if (! is_array($item) || blank($item['name'] ?? null) || blank($item['slug'] ?? null)) {
                continue;
            }

            $price = isset($item['price']) ? (int) round((float) $item['price'] * 100) : null;

            if ($item['event'] ?? false) {
                $start = now(Config::timezone())->startOfDay()->addDays((int) ($item['in_days'] ?? 14))->setTimeFromTimeString((string) ($item['time'] ?? '18:00'));

                Event::query()->create([
                    'title' => mb_substr((string) $item['name'], 0, 200),
                    'slug' => mb_substr((string) $item['slug'], 0, 200),
                    'description' => $item['description'] ?? null,
                    'starts_at' => $start->copy()->utc(),
                    'ends_at' => $start->copy()->addHours((int) ($item['hours'] ?? 2))->utc(),
                    'location' => $item['location'] ?? null,
                    'capacity' => $item['capacity'] ?? null,
                    'price' => $price === null ? null : $item['price'].' ر.س',
                    'price_amount' => $price,
                    'is_active' => true,
                ]);
                $count++;

                continue;
            }

            Service::query()->create([
                'name' => mb_substr((string) $item['name'], 0, 160),
                'slug' => mb_substr((string) $item['slug'], 0, 160),
                'description' => $item['description'] ?? null,
                'duration' => (int) ($item['duration'] ?? 30),
                'buffer' => (int) ($item['buffer'] ?? 0),
                'capacity' => (int) ($item['capacity'] ?? 1),
                'price' => $price === null ? null : $item['price'].' ر.س',
                'price_amount' => $price,
                'location' => $item['location'] ?? null,
                'is_active' => true,
                'sort' => $i,
            ]);

            $count++;
        }

        return ['count' => $count, 'link' => $link];
    }

    public function sitemap(): array
    {
        $base = Config::base();

        return array_merge(
            [['loc' => url('/'.$base), 'lastmod' => null]],
            Service::query()->active()->get(['slug', 'updated_at'])->map(fn ($s) => ['loc' => url('/'.$base.'/'.rawurlencode($s->slug)), 'lastmod' => $s->updated_at])->all(),
            Event::query()->upcoming()->get(['slug', 'updated_at'])->map(fn ($e) => ['loc' => url('/'.$base.'/event/'.rawurlencode($e->slug)), 'lastmod' => $e->updated_at])->all(),
        );
    }

    public function expand(string $html): string
    {
        if (! str_contains($html, 'data-qalam-booking')) {
            return $html;
        }

        return (string) preg_replace_callback('~<div[^>]*data-qalam-booking="(service|event):(\d+)"[^>]*></div>~', function (array $m) {
            $item = $m[1] === 'service' ? Service::query()->active()->find((int) $m[2]) : Event::query()->upcoming()->find((int) $m[2]);

            if (! $item) {
                return '';
            }

            return view('qalam-bookings::card', [
                'title' => $item->name ?? $item->title,
                'meta' => $m[1] === 'service' ? $item->duration.' '.__('qalam-bookings::messages.minutes').($item->price ? ' · '.$item->price : '') : qalam_date($item->starts_at, true).($item->location ? ' · '.$item->location : ''),
                'url' => url('/'.Config::base().($m[1] === 'event' ? '/event/' : '/').rawurlencode($item->slug)),
                'button' => __($m[1] === 'service' ? 'qalam-bookings::messages.book' : 'qalam-bookings::messages.register'),
            ])->render();
        }, $html);
    }

    /** Contacts for Sales -> Customers. */
    public static function customerRows(): array
    {
        return \QalamBookings\Models\Booking::query()->toBase()->latest('id')->limit(\App\Core\Customers\Directory::LIMIT_PER_SOURCE)
            ->get(['name', 'email', 'phone', 'created_at'])
            ->map(fn ($b) => ['name' => $b->name, 'email' => $b->email, 'phone' => $b->phone, 'at' => strtotime((string) $b->created_at)])
            ->map(fn (array $row) => $row + ['source' => __('customers.from.bookings')])->all();
    }
}
