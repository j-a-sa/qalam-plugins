<?php

use App\Core\Security\AntiBot;
use App\Core\Settings\Settings;
use App\Models\User;
use App\Plugins\PluginManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use QalamHelpdesk\Desk;
use QalamHelpdesk\Models\Message;
use QalamHelpdesk\Models\Ticket;
use Tests\TestCase;

pest()->extend(TestCase::class)->use(RefreshDatabase::class);

beforeEach(function () {
    Storage::fake('local');
    config(['mail.default' => 'array']);
    expect(app(PluginManager::class)->activate('qalam-helpdesk'))->toBe([]);
});

function hdMails(): array
{
    return app('mailer')->getSymfonyTransport()->messages()->map(fn ($m) => $m->getOriginalMessage())->all();
}

function hdOpen(array $data = [], string $ip = '10.1.0.1')
{
    $token = AntiBot::token();
    test()->travel(10)->seconds();

    return test()->withServerVariables(['REMOTE_ADDR' => $ip])->post('/qalam-helpdesk/new', $data + [
        'name' => 'خالد', 'email' => 'khaled@example.com', 'subject' => 'لا أستطيع الدخول', 'body' => 'تظهر رسالة خطأ عند الدخول',
        '_t' => $token, '_locale' => 'ar',
    ], ['Accept' => 'application/json']);
}

it('opens a ticket from the support page and emails a private link', function () {
    User::factory()->role('admin')->create(['email' => 'boss@example.com']);
    app(Settings::class)->set('plugin.qalam-helpdesk', ['categories' => "الفواتير\nمشكلة تقنية"]);

    $this->get('/support')->assertOk()->assertSee('افتح تذكرة دعم')->assertSee('مشكلة تقنية')->assertSee('name="file"', false);

    $png = UploadedFile::fake()->image('screen.png', 20, 20);
    $response = hdOpen(['category' => 'مشكلة تقنية', 'file' => $png])->assertOk()->assertJsonPath('ok', true);

    $ticket = Ticket::query()->firstOrFail();
    expect($ticket)->status->toBe('open')->category->toBe('مشكلة تقنية')->locale->toBe('ar')
        ->and($ticket->reference)->toMatch('/^T-[A-Z0-9]{6}$/')
        ->and($response->json('redirect'))->toBe($ticket->link().'&done=opened')
        ->and($ticket->messages()->first()->file_name)->toBe('screen.png');

    $mails = hdMails();
    expect($mails)->toHaveCount(2)
        ->and($mails[0]->getTo()[0]->getAddress())->toBe('khaled@example.com')
        ->and($mails[0]->getTextBody())->toContain($ticket->link())
        ->and($mails[1]->getTo()[0]->getAddress())->toBe('boss@example.com')
        ->and($mails[1]->getReplyTo()[0]->getAddress())->toBe('khaled@example.com');
});

it('shows a ticket only with its key and lets the customer reply, download and close', function () {
    $ticket = Desk::open(['name' => 'سارة', 'email' => 's@example.com', 'subject' => 'سؤال', 'body' => 'أول رسالة'], UploadedFile::fake()->createWithContent('a.pdf', "%PDF-1.4\n%%EOF"));
    $key = (string) $ticket->access_key;
    $staff = User::factory()->role('admin')->create();
    Desk::staffReply($ticket, $staff, 'ملاحظة سرية للفريق', true);
    Desk::staffReply($ticket, $staff, 'جرّبي إعادة تعيين كلمة المرور');

    $this->get('/support/t/'.$ticket->reference)->assertNotFound();
    $this->get('/support/t/'.$ticket->reference.'?k=wrong')->assertNotFound();
    $page = $this->get('/support/t/'.$ticket->reference.'?k='.$key)->assertOk()
        ->assertSee('<div class="qh-body">أول رسالة</div>', false)->assertSee('جرّبي إعادة تعيين كلمة المرور')->assertDontSee('ملاحظة سرية للفريق')->assertSee('تم الرد')
        ->assertHeader('Referrer-Policy', 'no-referrer');
    expect($page->headers->get('X-Robots-Tag'))->toBe('noindex');

    $file = $ticket->messages()->whereNotNull('file_path')->firstOrFail();
    $this->get('/qalam-helpdesk/file/'.$file->id.'?k='.$key)->assertOk()->assertDownload('a.pdf');
    $this->get('/qalam-helpdesk/file/'.$file->id.'?k=nope')->assertNotFound();

    $this->post('/qalam-helpdesk/reply/'.$ticket->reference, ['k' => 'nope', 'body' => 'x'])->assertNotFound();
    $this->post('/qalam-helpdesk/reply/'.$ticket->reference, ['k' => $key, 'body' => 'لم تنجح'])->assertRedirect($ticket->link().'&done=replied#reply');
    expect($ticket->fresh()->status)->toBe('open')->and($ticket->messages()->count())->toBe(4);

    $this->post('/qalam-helpdesk/close/'.$ticket->reference, ['k' => $key])->assertRedirect();
    expect($ticket->fresh()->status)->toBe('closed');
});

it('emails staff replies in the customer language and keeps internal notes quiet', function () {
    app(Settings::class)->set('general.default_locale', 'ar');
    app(Settings::class)->set('languages.enabled', ['ar', 'en']);
    app()->setLocale('en');
    $ticket = Desk::open(['name' => 'Sam', 'email' => 'sam@example.com', 'subject' => 'Refund', 'body' => 'Please help']);
    app()->setLocale('ar');
    $before = count(hdMails());

    Desk::staffReply($ticket, User::factory()->role('admin')->create(), 'Internal only', true);
    expect(count(hdMails()))->toBe($before)->and($ticket->fresh()->status)->toBe('open');

    Desk::staffReply($ticket, User::factory()->role('admin')->create(), 'Your refund is on its way.');
    $mail = collect(hdMails())->last();
    expect($mail->getSubject())->toContain('New reply')->and($mail->getTextBody())->toContain('Your refund is on its way.')->toContain('/en/support/t/')
        ->and($ticket->fresh()->status)->toBe('answered')->and(app()->getLocale())->toBe('ar');
});

it('refuses bad attachments, missing fields and bots', function () {
    hdOpen(['file' => UploadedFile::fake()->createWithContent('x.pdf', '<html>no</html>')])->assertStatus(422)->assertJsonPath('message', 'يجب أن يكون المرفق صورة أو ملف PDF حتى 5 ميجابايت.');
    hdOpen(['subject' => '', 'email' => 'bad'], '10.1.0.2')->assertStatus(422);

    $this->post('/qalam-helpdesk/new', ['name' => 'Bot', 'email' => 'b@example.com', 'subject' => 's', 'body' => 'b'], ['Accept' => 'application/json'])->assertOk();
    expect(Ticket::query()->count())->toBe(0);

    foreach (range(1, 3) as $i) {
        hdOpen([], '10.1.0.9')->assertOk();
    }

    expect(Ticket::query()->count())->toBe(3);
});

it('sends lost links without saying whether the address has tickets', function () {
    $ticket = Desk::open(['name' => 'سارة', 'email' => 's@example.com', 'subject' => 'سؤال', 'body' => 'نص']);
    $count = count(hdMails());

    $token = AntiBot::token();
    $this->travel(5)->seconds();
    $this->post('/qalam-helpdesk/lookup', ['email' => 'nobody@example.com', '_t' => $token])->assertRedirect(url('/support').'?links=1#lookup');
    expect(count(hdMails()))->toBe($count);

    $this->post('/qalam-helpdesk/lookup', ['email' => 's@example.com', '_t' => $token])->assertRedirect(url('/support').'?links=1#lookup');
    expect(count(hdMails()))->toBe($count + 1)->and(collect(hdMails())->last()->getTextBody())->toContain($ticket->link());
});

it('gives staff the ticket pages and keeps others out', function () {
    $ticket = Desk::open(['name' => 'سارة', 'email' => 's@example.com', 'subject' => 'مشكلة الدفع', 'body' => 'لم يكتمل الدفع'], UploadedFile::fake()->createWithContent('a.pdf', "%PDF-1.4\n%%EOF"));
    $admin = User::factory()->role('admin')->create();
    Desk::staffReply($ticket, $admin, 'ملاحظة داخلية مهمة', true);

    $this->actingAs($admin)->get('/admin/qalam-helpdesk')->assertOk()->assertSee('مشكلة الدفع');
    $this->actingAs($admin)->get('/admin/qalam-helpdesk/'.$ticket->id)->assertOk()->assertSee('<div style="white-space:pre-wrap">لم يكتمل الدفع</div>', false)->assertSee('ملاحظة داخلية مهمة');
    $file = $ticket->messages()->whereNotNull('file_path')->firstOrFail();
    $this->actingAs($admin)->get('/qalam-helpdesk/file/'.$file->id)->assertOk();

    $this->actingAs(User::factory()->role('editor')->create());
    expect(\QalamHelpdesk\Filament\Resources\Tickets\TicketResource::canViewAny())->toBeFalse();
    $this->get('/qalam-helpdesk/file/'.$file->id)->assertNotFound();

    $path = $file->file_path;
    $ticket->delete();
    expect(Storage::disk('local')->exists($path))->toBeFalse()->and(Message::query()->count())->toBe(0);
});

it('closes answered tickets after the waiting period and keeps robots out', function () {
    $ticket = Desk::open(['name' => 'سارة', 'email' => 's@example.com', 'subject' => 'سؤال', 'body' => 'نص']);
    Desk::staffReply($ticket, User::factory()->role('admin')->create(), 'تم');
    $waiting = Desk::open(['name' => 'علي', 'email' => 'a@example.com', 'subject' => 'سؤال آخر', 'body' => 'نص']);
    Ticket::query()->update(['last_reply_at' => now()->subDays(8)]);

    $schedule = app(\Illuminate\Console\Scheduling\Schedule::class);
    app(PluginManager::class)->instance('qalam-helpdesk')->schedule($schedule);
    collect($schedule->events())->first(fn ($e) => $e->description === 'qalam-helpdesk:auto-close')->run(app());

    expect($ticket->fresh()->status)->toBe('closed')->and($waiting->fresh()->status)->toBe('open');
    $this->get('/robots.txt')->assertOk()->assertSee('Disallow: /support/t/');
});

it('serves the English support page', function () {
    app(Settings::class)->set('general.default_locale', 'ar');
    app(Settings::class)->set('languages.enabled', ['ar', 'en']);

    $this->get('/en/support')->assertOk()->assertSee('Open a support ticket')->assertSee('Lost the link to your ticket?');
    $this->get('/sitemap.xml')->assertOk()
        ->assertSee('<loc>'.e(url('/en/support')).'</loc>', false)
        ->assertSee('<xhtml:link rel="alternate" hreflang="ar" href="'.e(url('/support')).'"/>', false);
});
