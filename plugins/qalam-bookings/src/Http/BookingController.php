<?php

namespace QalamBookings\Http;

use App\Http\Controllers\FrontendController;
use App\Plugins\Hooks;
use App\Themes\ThemeRenderer;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use QalamBookings\Config;
use QalamBookings\Expiry;
use QalamBookings\Models\Booking;
use QalamBookings\Models\Event;
use QalamBookings\Models\Service;
use QalamBookings\Notifier;
use QalamBookings\Slots;
use RuntimeException;
use Symfony\Component\HttpFoundation\Response;

class BookingController
{
    private const OPEN_PER_VISITOR = 5;

    private const OPEN_PER_PHONE = 3;

    private const OPEN_SEATS = 10;

    private function labels(): array
    {
        return collect(['services', 'events', 'book', 'register', 'choose_day', 'choose_time', 'no_slots', 'details', 'name', 'phone', 'email', 'optional', 'notes', 'seats', 'confirm', 'sending', 'network', 'duration_minutes', 'price', 'location', 'seats_left', 'full', 'back', 'nothing', 'your_booking', 'status', 'when', 'add_calendar', 'cancel', 'cancel_confirm', 'cancelled_note', 'minutes'])
            ->mapWithKeys(fn ($k) => [$k => __('qalam-bookings::messages.'.$k)])
            ->all();
    }

    private function base(): string
    {
        return url('/'.Config::base());
    }

    public function index(): Response
    {
        $locale = FrontendController::bootLocale();
        $title = (string) (Config::get()['title_'.$locale] ?? '') ?: __('qalam-bookings::messages.title');
        request()->attributes->set('qalam.no_cache', true);

        return app(ThemeRenderer::class)->render(['@qalam-bookings/index'], [
            'bookings' => [
                'title' => $title,
                'services' => Service::query()->active()->orderBy('sort')->get()->map(fn (Service $s) => $this->serviceCard($s))->all(),
                'events' => Event::query()->upcoming()->orderBy('starts_at')->get()->map(fn (Event $e) => $this->eventCard($e))->all(),
            ],
            'labels' => $this->labels(),
            'seo' => ['title' => $title, 'canonical' => $this->base()],
        ]);
    }

    public function service(string $slug): Response
    {
        FrontendController::bootLocale();
        Expiry::lazy();
        request()->attributes->set('qalam.no_cache', true);
        $service = Service::query()->active()->where('slug', $slug)->first();

        if (! $service) {
            return app(FrontendController::class)->notFound();
        }

        return app(ThemeRenderer::class)->render(['@qalam-bookings/service'], [
            'service' => $this->serviceCard($service) + ['description' => nl2br(e((string) $service->description), false)],
            'form' => $this->form(url('/'.Config::base().'/'.rawurlencode($service->slug)), url('/'.Config::base().'/slots/'.rawurlencode($service->slug))),
            'days' => Slots::days(),
            'labels' => $this->labels(),
            'seo' => ['title' => $service->name, 'canonical' => url('/'.Config::base().'/'.rawurlencode($service->slug))],
        ]);
    }

    public function slots(string $slug, Request $request): JsonResponse
    {
        FrontendController::bootLocale();
        Expiry::lazy();
        $service = Service::query()->active()->where('slug', $slug)->firstOrFail();

        return response()->json(['slots' => Slots::forDate($service, (string) $request->query('date'))]);
    }

    public function event(string $slug): Response
    {
        FrontendController::bootLocale();
        Expiry::lazy();
        request()->attributes->set('qalam.no_cache', true);
        $event = Event::query()->where('is_active', true)->where('slug', $slug)->first();

        if (! $event) {
            return app(FrontendController::class)->notFound();
        }

        return app(ThemeRenderer::class)->render(['@qalam-bookings/event'], [
            'event' => $this->eventCard($event) + ['description' => nl2br(e((string) $event->description), false), 'past' => $event->starts_at->isPast()],
            'form' => $this->form(url('/'.Config::base().'/event/'.rawurlencode($event->slug))),
            'labels' => $this->labels(),
            'schema' => json_encode(self::eventSchema($event), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG),
            'seo' => ['title' => $event->title, 'image' => $event->cover ? \Illuminate\Support\Facades\Storage::disk('uploads')->url($event->cover) : null],
        ]);
    }

    public function bookService(Request $request, string $slug): JsonResponse
    {
        FrontendController::bootLocale();
        Expiry::lazy();
        $service = Service::query()->active()->where('slug', $slug)->first();

        if (! $service) {
            return $this->fail(__('qalam-bookings::messages.not_found'), 404);
        }

        if ($error = $this->guard($request)) {
            return $error;
        }

        [$data, $errors] = $this->validated($request);

        try {
            $start = CarbonImmutable::parse((string) $request->input('starts_at'))->utc();
        } catch (\Throwable) {
            $errors[] = __('qalam-bookings::messages.choose_time');
            $start = null;
        }

        if ($errors !== []) {
            return $this->fail(implode(' ', $errors));
        }

        try {
            $booking = DB::transaction(function () use ($service, $start, $data) {
                Service::query()->whereKey($service->id)->lockForUpdate()->first();

                if (! Slots::isAvailable($service, $start)) {
                    throw new RuntimeException(__('qalam-bookings::messages.slot_taken'));
                }

                return Booking::query()->create($data + [
                    'service_id' => $service->id,
                    'title' => $service->name,
                    'starts_at' => $start,
                    'ends_at' => $start->addMinutes($service->duration),
                    'seats' => 1,
                ]);
            });
        } catch (RuntimeException $e) {
            return $this->fail($e->getMessage());
        }

        Notifier::received($booking);

        return response()->json(['ok' => true, 'redirect' => $booking->url()]);
    }

    public function register(Request $request, string $slug): JsonResponse
    {
        FrontendController::bootLocale();
        Expiry::lazy();
        $event = Event::query()->upcoming()->where('slug', $slug)->first();

        if (! $event) {
            return $this->fail(__('qalam-bookings::messages.not_found'), 404);
        }

        if ($error = $this->guard($request)) {
            return $error;
        }

        $seats = max(1, min(10, (int) $request->input('seats', 1)));
        [$data, $errors] = $this->validated($request, $seats);

        if ($errors !== []) {
            return $this->fail(implode(' ', $errors));
        }

        try {
            $booking = DB::transaction(function () use ($event, $data, $seats) {
                $locked = Event::query()->whereKey($event->id)->lockForUpdate()->first();

                if ($locked->capacity !== null && $locked->seatsLeft() < $seats) {
                    throw new RuntimeException(__('qalam-bookings::messages.event_full'));
                }

                return Booking::query()->create($data + [
                    'event_id' => $locked->id,
                    'title' => $locked->title,
                    'starts_at' => $locked->starts_at,
                    'ends_at' => $locked->ends_at ?? $locked->starts_at->copy()->addHours(2),
                    'seats' => $seats,
                ]);
            });
        } catch (RuntimeException $e) {
            return $this->fail($e->getMessage());
        }

        Notifier::received($booking);

        return response()->json(['ok' => true, 'redirect' => $booking->url()]);
    }

    public function show(string $token): Response
    {
        FrontendController::bootLocale();
        request()->attributes->set('qalam.no_cache', true);
        $booking = Booking::query()->where('token', $token)->first();

        if (! $booking) {
            return app(FrontendController::class)->notFound();
        }

        app()->setLocale($booking->locale ?: app()->getLocale());
        // The URL is the booking's secret link: keep it out of analytics tags and Referer headers.
        request()->attributes->set('qalam.sensitive', true);

        $response = app(ThemeRenderer::class)->render(['@qalam-bookings/booking'], [
            'booking' => [
                'title' => $booking->title,
                'when' => $booking->whenText(),
                'status' => Booking::statusLabels()[$booking->status] ?? $booking->status,
                'status_key' => $booking->status,
                'name' => $booking->name,
                'seats' => $booking->seats,
                'location' => (string) ($booking->service?->location ?? $booking->event?->location ?? ''),
                'ics' => url('/'.Config::base().'/booking/'.$booking->token.'.ics'),
                'cancel' => in_array($booking->status, Booking::HOLDING, true) && $booking->starts_at->isFuture() ? url('/'.Config::base().'/booking/'.$booking->token.'/cancel') : null,
                'home' => $this->base(),
            ],
            'labels' => $this->labels(),
            'seo' => ['title' => __('qalam-bookings::messages.your_booking'), 'noindex' => true],
        ]);
        $response->headers->set('Referrer-Policy', 'no-referrer');

        return $response;
    }

    public function ics(string $token): Response
    {
        $booking = Booking::query()->where('token', $token)->firstOrFail();

        return response($booking->ics(), 200, [
            'Content-Type' => 'text/calendar; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="booking-'.$booking->id.'.ics"',
        ]);
    }

    public function cancel(string $token): Response
    {
        $booking = Booking::query()->where('token', $token)->first();

        if ($booking && in_array($booking->status, Booking::HOLDING, true) && $booking->starts_at->isFuture()
            && Booking::query()->whereKey($booking->id)->whereIn('status', Booking::HOLDING)->update(['status' => 'cancelled', 'updated_at' => now()]) === 1) {
            $booking->status = 'cancelled';
            $booking->syncOriginalAttribute('status');
            \App\Plugins\Hooks::doAction('qalam-bookings.status', $booking, 'cancelled');
            Notifier::customer($booking, 'cancelled');
        }

        $response = redirect()->to($booking ? $booking->url() : $this->base());
        $response->headers->set('Referrer-Policy', 'no-referrer');

        return $response;
    }

    private function form(string $action, ?string $slots = null): array
    {
        return [
            'action' => $action,
            'slots' => $slots,
            'token' => \App\Core\Security\AntiBot::token(),
            'require_email' => (bool) Config::get()['require_email'],
            'captcha' => (string) Hooks::applyFilters('captcha.widget', '', 'bookings'),
        ];
    }

    private function guard(Request $request): ?JsonResponse
    {
        $key = 'qalam-bookings:'.sha1((string) $request->ip());

        if (RateLimiter::tooManyAttempts($key, 5)) {
            return $this->fail(__('qalam-bookings::messages.too_many'), 429);
        }

        RateLimiter::hit($key, 60);

        if (! \App\Core\Security\AntiBot::passes($request, 3)) {
            return $this->fail(__('qalam-bookings::messages.try_again'));
        }

        if (is_string($captcha = Hooks::applyFilters('captcha.verify', null, $request, 'bookings'))) {
            return $this->fail($captcha);
        }

        return null;
    }

    /**
     * Open future bookings per phone (in any spelling of the number) and per visitor are capped, both in bookings
     * and in seats, so nobody can hold the calendar or an event.
     */
    private function openBookings(string $phone, string $ipHash, int $seats): bool
    {
        $open = Booking::query()->whereIn('status', Booking::HOLDING)->where('starts_at', '>', now());
        $same = \App\Core\Customers\Directory::phone($phone);
        $byVisitor = (clone $open)->where('ip_hash', $ipHash)->get(['seats']);
        $byPhone = (clone $open)->get(['phone', 'seats'])->filter(fn ($b) => \App\Core\Customers\Directory::phone((string) $b->phone) === $same);

        return $byVisitor->count() >= self::OPEN_PER_VISITOR || $byVisitor->sum(fn ($b) => max(1, (int) $b->seats)) + $seats > self::OPEN_SEATS
            || $byPhone->count() >= self::OPEN_PER_PHONE || $byPhone->sum(fn ($b) => max(1, (int) $b->seats)) + $seats > self::OPEN_SEATS;
    }

    private function validated(Request $request, int $seats = 1): array
    {
        $t = fn (string $key) => __('qalam-bookings::messages.'.$key);
        $phone = preg_replace('/[\s\-()]/', '', \App\Core\Arabic\ArabicText::toLatinDigits((string) $request->input('phone')));
        $data = [
            'name' => trim(strip_tags((string) $request->input('name'))),
            'phone' => $phone,
            'email' => mb_strtolower(trim((string) $request->input('email'))) ?: null,
            'notes' => trim(strip_tags((string) $request->input('notes'))) ?: null,
            'status' => Config::get()['auto_confirm'] ? 'confirmed' : 'pending',
            'locale' => app()->getLocale(),
            'ip_hash' => hash('sha256', (string) $request->ip().config('app.key')),
        ];
        $errors = [];

        if (mb_strlen($data['name']) < 2 || mb_strlen($data['name']) > 120) {
            $errors[] = $t('invalid_name');
        }

        if (! preg_match('/^\+?\d{9,15}$/', $phone)) {
            $errors[] = $t('invalid_phone');
        } elseif ($this->openBookings($phone, $data['ip_hash'], $seats)) {
            $errors[] = $t('too_many_bookings');
        }

        if (($data['email'] === null && Config::get()['require_email']) || ($data['email'] !== null && filter_var($data['email'], FILTER_VALIDATE_EMAIL) === false)) {
            $errors[] = $t('invalid_email');
        }

        if ($data['notes'] !== null && mb_strlen($data['notes']) > 1000) {
            $errors[] = $t('invalid_notes');
        }

        return [$data, $errors];
    }

    private function fail(string $message, int $status = 422): JsonResponse
    {
        return response()->json(['ok' => false, 'message' => $message], $status);
    }

    /** schema.org Event, so search engines can show the date, place and price of the event. */
    public static function eventSchema(Event $event): array
    {
        $url = url('/'.Config::base().'/event/'.rawurlencode($event->slug));
        $left = $event->seatsLeft();

        return array_filter([
            '@context' => 'https://schema.org',
            '@type' => 'Event',
            'name' => $event->title,
            'description' => \Illuminate\Support\Str::limit(strip_tags((string) $event->description), 300) ?: null,
            'startDate' => $event->starts_at?->toIso8601String(),
            'endDate' => $event->ends_at?->toIso8601String(),
            'eventStatus' => 'https://schema.org/EventScheduled',
            'eventAttendanceMode' => 'https://schema.org/OfflineEventAttendanceMode',
            'location' => filled($event->location) ? ['@type' => 'Place', 'name' => (string) $event->location, 'address' => (string) $event->location] : null,
            'image' => $event->cover ? [\Illuminate\Support\Facades\Storage::disk('uploads')->url($event->cover)] : null,
            'url' => $url,
            'offers' => $event->price_amount !== null ? [
                '@type' => 'Offer',
                'price' => number_format(((int) $event->price_amount) / 100, 2, '.', ''),
                'priceCurrency' => \App\Core\Business\Currency::code(),
                'availability' => $left === 0 ? 'https://schema.org/SoldOut' : 'https://schema.org/InStock',
                'url' => $url,
            ] : null,
        ], fn ($value) => $value !== null);
    }

    /** The price text staff wrote, or the amount in the site currency when only an amount is set. */
    public static function priceText(object $item): string
    {
        $text = trim((string) $item->price);

        return $text !== '' || $item->price_amount === null ? $text : \App\Core\Business\Currency::format((int) $item->price_amount, null, null, true);
    }

    private function serviceCard(Service $s): array
    {
        return [
            'name' => $s->name,
            'url' => url('/'.Config::base().'/'.rawurlencode($s->slug)),
            'summary' => \Illuminate\Support\Str::limit(strip_tags((string) $s->description), 160),
            'duration' => $s->duration,
            'price' => self::priceText($s),
            'location' => (string) $s->location,
        ];
    }

    private function eventCard(Event $e): array
    {
        $left = $e->seatsLeft();

        return [
            'title' => $e->title,
            'url' => url('/'.Config::base().'/event/'.rawurlencode($e->slug)),
            'when' => qalam_date($e->starts_at, true),
            'location' => (string) $e->location,
            'price' => self::priceText($e),
            'cover' => $e->cover ? \Illuminate\Support\Facades\Storage::disk('uploads')->url($e->cover) : null,
            'seats_left' => $left,
            'full' => $left === 0,
            'summary' => \Illuminate\Support\Str::limit(strip_tags((string) $e->description), 160),
        ];
    }
}
