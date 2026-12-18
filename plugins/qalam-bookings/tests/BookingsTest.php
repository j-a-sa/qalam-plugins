<?php

use App\Core\Settings\Settings;
use App\Models\User;
use App\Plugins\PluginManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Livewire\Livewire;
use QalamBookings\Config;
use QalamBookings\Filament\Resources\Bookings\Pages\ListBookings;
use QalamBookings\Models\Booking;
use QalamBookings\Models\Event;
use QalamBookings\Models\Service;
use QalamBookings\Notifier;
use Tests\TestCase;

pest()->extend(TestCase::class)->use(RefreshDatabase::class);

function qbToken(): string
{
    return Crypt::encryptString((string) (now()->timestamp - 30));
}

function qbPerson(array $extra = []): array
{
    return array_merge(['name' => 'سارة', 'phone' => '0551234567', 'email' => 'sara@example.com', '_t' => qbToken()], $extra);
}

beforeEach(function () {
    config(['mail.default' => 'array']);
    $this->travelTo(\Carbon\Carbon::parse('2026-11-29 05:00:00', 'UTC'));
    app(Settings::class)->set('datetime.timezone', 'Asia/Riyadh');
    expect(app(PluginManager::class)->activate('qalam-bookings'))->toBe([]);
    Config::save(['closed_dates' => ['2026-12-01'], 'lead_hours' => 2]);
    $this->service = Service::query()->create(['name' => 'استشارة', 'duration' => 60, 'capacity' => 1, 'location' => 'الرياض']);
});

it('offers slots inside working hours after the notice period', function () {
    $slots = $this->getJson('/book/slots/'.$this->service->slug.'?date=2026-11-29')->assertOk()->json('slots');

    expect(collect($slots)->pluck('time')->all())->toBe(['10:00', '11:00', '12:00', '13:00', '14:00', '15:00', '16:00'])
        ->and($slots[0]['starts_at'])->toBe('2026-11-29T07:00:00+00:00');

    $this->getJson('/book/slots/'.$this->service->slug.'?date=2026-12-04')->assertJson(['slots' => []]);
    $this->getJson('/book/slots/'.$this->service->slug.'?date=2026-12-01')->assertJson(['slots' => []]);
    $this->get('/book')->assertOk()->assertSee('استشارة');
    $this->get('/book/'.$this->service->slug)->assertOk()->assertSee('data-date="2026-11-30"', false)->assertDontSee('data-date="2026-12-01"', false);
});

it('books a slot once and frees it when cancelled', function () {
    $start = '2026-11-29T07:00:00+00:00';

    $response = $this->postJson('/book/'.$this->service->slug, qbPerson(['starts_at' => $start]))->assertOk()->assertJson(['ok' => true]);
    $booking = Booking::query()->sole();

    expect($booking)->status->toBe('pending')->title->toBe('استشارة')
        ->and($booking->ends_at->diffInMinutes($booking->starts_at, true))->toEqual(60)
        ->and($response->json('redirect'))->toBe($booking->url());

    $this->postJson('/book/'.$this->service->slug, qbPerson(['starts_at' => $start, 'phone' => '0559999999']))->assertStatus(422);
    expect(app('mail.manager')->mailer('array')->getSymfonyTransport()->messages())->toHaveCount(1);

    $this->get($booking->url())->assertOk()->assertSee('استشارة')->assertSee('بانتظار التأكيد');
    $this->get($booking->url().'.ics')->assertOk()->assertHeader('Content-Type', 'text/calendar; charset=UTF-8')->assertSee('DTSTART:20261129T070000Z');

    $this->post($booking->url().'/cancel')->assertRedirect($booking->url());
    expect($booking->fresh()->status)->toBe('cancelled');
    $this->postJson('/book/'.$this->service->slug, qbPerson(['starts_at' => $start, '_t' => qbToken()]))->assertOk();
});

it('refuses start times between slots so one booking cannot block two', function () {
    $this->postJson('/book/'.$this->service->slug, qbPerson(['starts_at' => '2026-11-29T07:00:59+00:00']))->assertStatus(422);
    expect(Booking::query()->count())->toBe(0);

    $this->postJson('/book/'.$this->service->slug, qbPerson(['starts_at' => '2026-11-29T07:00:00+00:00', '_t' => qbToken()]))->assertOk();
    expect(Booking::query()->count())->toBe(1);
});

it('registers event seats up to capacity', function () {
    $event = Event::query()->create(['title' => 'ورشة فخار', 'starts_at' => now()->addDays(5), 'capacity' => 3]);

    $this->postJson('/book/event/'.$event->slug, qbPerson(['seats' => 2]))->assertOk();
    $this->postJson('/book/event/'.$event->slug, qbPerson(['seats' => 2, 'phone' => '0550000000']))->assertStatus(422);

    expect($event->seatsLeft())->toBe(1);
    $this->get('/book/event/'.$event->slug)->assertOk()->assertSee('المقاعد المتبقية: 1');
});

it('sends reminders and lets staff confirm bookings', function () {
    $booking = Booking::query()->create(['service_id' => $this->service->id, 'title' => 'استشارة', 'starts_at' => now()->addHours(3), 'ends_at' => now()->addHours(4), 'name' => 'سارة', 'phone' => '0551234567', 'email' => 'sara@example.com', 'status' => 'pending', 'locale' => 'ar']);
    $this->actingAs(User::factory()->role('admin')->create());

    Livewire::test(ListBookings::class)->callTableAction('confirm', $booking)->assertHasNoTableActionErrors();
    expect($booking->fresh()->status)->toBe('confirmed')
        ->and(Notifier::reminders())->toBe(1)
        ->and(Notifier::reminders())->toBe(0)
        ->and(app('mail.manager')->mailer('array')->getSymfonyTransport()->messages())->toHaveCount(2)
        ->and($booking->fresh()->whatsappUrl())->toStartWith('https://wa.me/966551234567?text=');
});

it('cancels unconfirmed bookings after the expiry and frees their slots', function () {
    $start = '2026-11-29T07:00:00+00:00';
    $this->postJson('/book/'.$this->service->slug, qbPerson(['starts_at' => $start]))->assertOk();
    $old = Booking::query()->sole();
    $confirmed = Booking::query()->create(['service_id' => $this->service->id, 'title' => 'x', 'starts_at' => now()->addDays(2), 'ends_at' => now()->addDays(2)->addHour(), 'name' => 'ع', 'phone' => '0551234567', 'status' => 'confirmed']);
    $old->forceFill(['created_at' => now()->subHours(49)])->saveQuietly();
    $confirmed->forceFill(['created_at' => now()->subHours(49)])->saveQuietly();

    expect(\QalamBookings\Expiry::run())->toBe(1)
        ->and($old->fresh()->status)->toBe('cancelled')
        ->and($confirmed->fresh()->status)->toBe('confirmed')
        ->and($old->fresh()->starts_at->toIso8601String())->toBe('2026-11-29T07:00:00+00:00');

    $this->postJson('/book/'.$this->service->slug, qbPerson(['starts_at' => $start, 'phone' => '0558888888', '_t' => qbToken()]))->assertOk();

    Config::save(['pending_expiry_hours' => 0]);
    Booking::query()->update(['created_at' => now()->subDays(30)]);
    expect(\QalamBookings\Expiry::run())->toBe(0);
});

it('expires pending bookings lazily from page views when cron is missing', function () {
    $event = Event::query()->create(['title' => 'ورشة', 'starts_at' => now()->addDays(5), 'capacity' => 2]);
    $this->postJson('/book/event/'.$event->slug, qbPerson(['seats' => 2]))->assertOk();
    Booking::query()->update(['created_at' => now()->subHours(49)]);
    \Illuminate\Support\Facades\Cache::forget('qalam-bookings:expire-pending');

    $this->get('/book/event/'.$event->slug)->assertOk()->assertSee('المقاعد المتبقية: 2');
});

it('keeps the booking link out of analytics and referrers', function () {
    $booking = Booking::query()->create(['service_id' => $this->service->id, 'title' => 'استشارة', 'starts_at' => now()->addDays(2), 'ends_at' => now()->addDays(2)->addHour(), 'name' => 'سارة', 'phone' => '0551234567', 'status' => 'pending']);

    $this->get($booking->url())->assertOk()->assertHeader('Referrer-Policy', 'no-referrer');
    expect(request()->attributes->get('qalam.sensitive'))->toBeTrue();
});

it('filters today by the site timezone', function () {
    // 05:00 UTC = 08:00 in Riyadh. 22:30 UTC the day before is 01:30 today in Riyadh.
    [$from, $to] = \QalamBookings\Filament\Resources\Bookings\BookingResource::localDay();
    expect($from->toIso8601String())->toBe('2026-11-28T21:00:00+00:00')
        ->and($to->toIso8601String())->toStartWith('2026-11-29T20:59:59');
});

it('creates booking times as DATETIME so updates never touch them', function () {
    $types = collect(\Illuminate\Support\Facades\Schema::getColumns('qalam_bookings'))->pluck('type_name', 'name');
    expect(strtolower($types['starts_at']))->toBe('datetime')->and(strtolower($types['ends_at']))->toBe('datetime');
});

it('describes an event to search engines with its date, place and price', function () {
    $event = Event::query()->create(['title' => 'ورشة فخار', 'starts_at' => now()->addDays(5), 'capacity' => 3, 'location' => 'جدة', 'price_amount' => 9900]);

    $this->get('/book/event/'.$event->slug)->assertOk()
        ->assertSee('"@type":"Event"', false)
        ->assertSee('"price":"99.00"', false)
        ->assertSee('"name":"جدة"', false);
});

it('shows and saves opening hours as typed, whatever the site timezone', function () {
    $this->actingAs(User::factory()->role('admin')->create());

    $page = Livewire::test(\QalamBookings\Filament\BookingSettingsPage::class)->assertSet('data.hours.sun.from', '09:00');
    $page->set('data.hours.sun.from', '08:30')->call('save')->assertHasNoErrors();

    expect(Config::get()['hours']['sun']['from'])->toBe('08:30');
});

it('moves registrations with their event and sends the reminder again', function () {
    $event = Event::query()->create(['title' => 'أمسية', 'starts_at' => now()->addDays(3), 'ends_at' => now()->addDays(3)->addHours(2), 'capacity' => 10, 'is_active' => true]);
    $booking = Booking::query()->create(['event_id' => $event->id, 'title' => 'أمسية', 'name' => 'سارة', 'phone' => '0551234567', 'status' => 'confirmed',
        'starts_at' => $event->starts_at, 'ends_at' => $event->ends_at, 'reminded_at' => now(), 'token' => str_repeat('a', 40)]);

    $event->update(['starts_at' => now()->addDays(5), 'ends_at' => now()->addDays(5)->addHours(2)]);

    expect($booking->fresh()->starts_at->equalTo($event->fresh()->starts_at))->toBeTrue()
        ->and($booking->fresh()->reminded_at)->toBeNull();
});

it('keeps links out of booking emails and sends a few an hour per address', function () {
    expect(Notifier::plainName('سارة https://spam.example/x www.win.com prize.sa/go'))->toBe('سارة');

    \Illuminate\Support\Facades\Cache::flush();
    $sent = fn () => collect(app('mail.manager')->mailer('array')->getSymfonyTransport()->messages())
        ->filter(fn ($m) => collect($m->getOriginalMessage()->getTo())->contains(fn ($a) => $a->getAddress() === 'victim@example.com'))->count();

    foreach (range(1, Notifier::CUSTOMER_EMAILS_PER_HOUR + 2) as $i) {
        $booking = Booking::query()->create(['service_id' => $this->service->id, 'title' => 'استشارة', 'name' => 'سارة', 'phone' => '05512345'.str_pad((string) $i, 2, '0', STR_PAD_LEFT),
            'email' => 'victim@example.com', 'status' => 'pending', 'starts_at' => now()->addDays($i), 'ends_at' => now()->addDays($i)->addHour(), 'token' => str_repeat((string) $i, 40)]);
        Notifier::received($booking);
    }

    expect($sent())->toBe(Notifier::CUSTOMER_EMAILS_PER_HOUR);
});

it('keeps the listing out of the page cache, and sends expiry emails after a visitor request', function () {
    foreach (range(1, 3) as $i) {
        $booking = Booking::query()->create(['service_id' => $this->service->id, 'title' => 'x', 'starts_at' => now()->addDays(3)->addHours($i), 'ends_at' => now()->addDays(3)->addHours($i + 1), 'name' => 'ع', 'phone' => '0551234567', 'email' => "p{$i}@example.com", 'status' => 'pending']);
        $booking->forceFill(['created_at' => now()->subHours(49)])->saveQuietly();
    }

    $this->get('/book')->assertOk()->assertHeaderMissing('X-Qalam-Cache');
    $sent = fn () => count(app('mail.manager')->mailer('array')->getSymfonyTransport()->messages());

    \QalamBookings\Expiry::lazy();
    expect(Booking::query()->where('status', 'cancelled')->count())->toBe(3)->and($sent())->toBe(0);

    app(\Illuminate\Support\Defer\DeferredCallbackCollection::class)->invoke();
    expect($sent())->toBe(3);
});

it('caps the seats one visitor or one phone number holds across open bookings', function () {
    $event = Event::query()->create(['title' => 'ورشة فخار', 'starts_at' => now()->addDays(5), 'capacity' => 50]);
    $url = '/book/event/'.$event->slug;

    $this->postJson($url, qbPerson(['seats' => 8]))->assertOk();
    $this->postJson($url, qbPerson(['seats' => 3, 'phone' => '0550000000', '_t' => qbToken()]))->assertStatus(422)->assertJson(['message' => __('qalam-bookings::messages.too_many_bookings')]);
    $this->withServerVariables(['REMOTE_ADDR' => '10.0.0.2'])->postJson($url, qbPerson(['seats' => 3, '_t' => qbToken()]))->assertStatus(422);
    $this->withServerVariables(['REMOTE_ADDR' => '10.0.0.3'])->postJson($url, qbPerson(['seats' => 3, 'phone' => '0550000000', '_t' => qbToken()]))->assertOk();
    $this->postJson($url, qbPerson(['seats' => 2, 'phone' => '0551111111', '_t' => qbToken()]))->assertOk();

    expect(Booking::query()->sum('seats'))->toEqual(13)->and($event->seatsLeft())->toBe(37);
});

it('sends new bookings to its own alert address, then the admin email, then the administrators', function () {
    User::factory()->role('admin')->create(['email' => 'boss@example.com']);
    $to = function () {
        $messages = app('mail.manager')->mailer('array')->getSymfonyTransport()->messages();

        return collect($messages)->map(fn ($m) => $m->getEnvelope()->getRecipients()[0]->getAddress())->all();
    };
    $book = fn (string $start) => $this->postJson('/book/'.$this->service->slug, qbPerson(['starts_at' => $start, 'email' => null]))->assertOk();

    $book('2026-11-29T07:00:00+00:00');
    expect($to())->toBe(['boss@example.com']);

    app(Settings::class)->set('general.admin_email', 'office@example.com');
    $book('2026-11-29T09:00:00+00:00');
    expect($to())->toBe(['boss@example.com', 'office@example.com']);

    Config::save(['notify_email' => 'desk@example.com']);
    $book('2026-11-29T10:00:00+00:00');
    expect($to())->toBe(['boss@example.com', 'office@example.com', 'desk@example.com']);
});
