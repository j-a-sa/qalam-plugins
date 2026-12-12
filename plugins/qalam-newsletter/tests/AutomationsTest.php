<?php

use App\Core\Settings\Settings;
use App\Models\User;
use App\Plugins\PluginManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Livewire\Livewire;
use QalamNewsletter\Automations;
use QalamNewsletter\Filament\Resources\Automations\Pages\CreateAutomation;
use QalamNewsletter\Filament\Resources\Automations\Pages\ListAutomations;
use QalamNewsletter\Filament\Resources\Campaigns\Pages\ListCampaigns;
use QalamNewsletter\Mailer;
use QalamNewsletter\Models\Automation;
use QalamNewsletter\Models\AutomationRun;
use QalamNewsletter\Models\AutomationSend;
use QalamNewsletter\Models\Campaign;
use QalamNewsletter\Models\Subscriber;
use QalamNewsletter\Models\Tag;
use QalamNewsletter\Templates;
use Tests\TestCase;

pest()->extend(TestCase::class)->use(RefreshDatabase::class);

function qnaPlugin(): QalamNewsletter\Plugin
{
    return app(PluginManager::class)->instance('qalam-newsletter');
}

function qnaSweep(): int
{
    return (new Automations(qnaPlugin()))->sweep(50);
}

function qnaSubjects(): array
{
    return app('mail.manager')->mailer('array')->getSymfonyTransport()->messages()
        ->map(fn ($m) => $m->getOriginalMessage()->getTo()[0]->getAddress().': '.$m->getOriginalMessage()->getSubject())->values()->all();
}

function qnaAutomation(array $attributes = [], ?array $steps = null): Automation
{
    $automation = Automation::query()->create($attributes + ['name' => 'ترحيب', 'trigger' => Automation::ON_CONFIRMED, 'status' => Automation::ACTIVE]);

    foreach ($steps ?? [[0, 0], [2, 0], [0, 3]] as $i => [$days, $hours]) {
        $automation->steps()->create(['position' => $i + 1, 'subject' => 'رسالة '.($i + 1), 'body' => '<p>مرحباً {name}</p>', 'delay_days' => $days, 'delay_hours' => $hours]);
    }

    return $automation;
}

function qnaConfirmed(string $email, array $extra = []): Subscriber
{
    $subscriber = Subscriber::query()->create($extra + ['email' => $email, 'status' => Subscriber::PENDING, 'locale' => 'ar']);
    $subscriber->activate();

    return $subscriber;
}

beforeEach(function () {
    config(['mail.default' => 'array', 'mail.from.address' => 'news@example.com']);
    expect(app(PluginManager::class)->activate('qalam-newsletter'))->toBe([]);
});

it('sends each step on time after the subscriber confirms, once', function () {
    $automation = qnaAutomation();
    $sara = qnaConfirmed('sara@example.com', ['name' => 'سارة']);
    Subscriber::query()->create(['email' => 'pending@example.com', 'status' => Subscriber::PENDING]);

    expect(qnaSweep())->toBe(1)
        ->and(qnaSweep())->toBe(0)
        ->and(qnaSubjects())->toBe(['sara@example.com: رسالة 1']);

    $this->travel(1)->days();
    expect(qnaSweep())->toBe(0);

    $this->travel(1)->days();
    $this->travel(1)->minutes();
    expect(qnaSweep())->toBe(1);

    $this->travel(2)->hours();
    expect(qnaSweep())->toBe(0);

    $this->travel(1)->hours();
    expect(qnaSweep())->toBe(1)->and(qnaSweep())->toBe(0);

    expect(qnaSubjects())->toBe(['sara@example.com: رسالة 1', 'sara@example.com: رسالة 2', 'sara@example.com: رسالة 3'])
        ->and(AutomationRun::query()->sole())->status->toBe(AutomationRun::DONE)->step->toBe(3)
        ->and($automation->steps()->pluck('sent_count')->all())->toBe([1, 1, 1])
        ->and(AutomationSend::query()->count())->toBe(3);

    $html = app('mail.manager')->mailer('array')->getSymfonyTransport()->messages()->first()->getOriginalMessage();
    expect($html->getHtmlBody())->toContain('مرحباً سارة')->toContain($sara->unsubscribeUrl())
        ->and($html->getHeaders()->get('List-Unsubscribe')->getBodyAsString())->toContain('/qalam-newsletter/unsubscribe/');
});

it('never sends a claimed step twice, even when sweeps overlap', function () {
    $automation = qnaAutomation(steps: [[0, 0], [0, 0]]);
    $sara = qnaConfirmed('sara@example.com');
    (new Automations(qnaPlugin()))->enrol();
    $first = $automation->steps()->first();

    AutomationSend::query()->create(['step_id' => $first->id, 'subscriber_id' => $sara->id, 'ok' => true, 'created_at' => now()]);
    $stale = AutomationRun::query()->sole();

    expect(qnaSweep())->toBe(0)
        ->and(qnaSweep())->toBe(1)
        ->and(qnaSubjects())->toBe(['sara@example.com: رسالة 2'])
        ->and(AutomationRun::query()->sole()->status)->toBe(AutomationRun::DONE);

    AutomationRun::query()->whereKey($stale->id)->update(['status' => AutomationRun::ACTIVE, 'step' => 0, 'next_at' => now()]);
    expect(qnaSweep())->toBe(0)->and(qnaSweep())->toBe(0)->and(qnaSubjects())->toHaveCount(1)
        ->and(AutomationRun::query()->sole()->status)->toBe(AutomationRun::DONE);

    expect((new Automations(qnaPlugin()))->enrol())->toBe(0)
        ->and(AutomationRun::query()->count())->toBe(1);
});

it('stops the series when the subscriber unsubscribes', function () {
    qnaAutomation();
    $sara = qnaConfirmed('sara@example.com');
    $ali = qnaConfirmed('ali@example.com');

    expect(qnaSweep())->toBe(2);

    $this->post('/qalam-newsletter/unsubscribe/'.$sara->token)->assertOk();
    expect(AutomationRun::query()->where('subscriber_id', $sara->id)->value('status'))->toBe(AutomationRun::STOPPED);

    $ali->forceFill(['status' => Subscriber::UNSUBSCRIBED])->saveQuietly();
    $this->travel(3)->days();

    expect(qnaSweep())->toBe(0)
        ->and(AutomationRun::query()->pluck('status')->all())->toBe([AutomationRun::STOPPED, AutomationRun::STOPPED])
        ->and(qnaSubjects())->toHaveCount(2);
});

it('holds every email while paused and sends when resumed', function () {
    $automation = qnaAutomation(['status' => Automation::PAUSED], [[0, 0]]);
    qnaConfirmed('sara@example.com');

    expect(qnaSweep())->toBe(0)->and(AutomationRun::query()->count())->toBe(0);

    $automation->update(['status' => Automation::ACTIVE]);
    expect(qnaSweep())->toBe(1);

    $automation->update(['status' => Automation::PAUSED]);
    $automation->steps()->create(['position' => 2, 'subject' => 'رسالة 2', 'body' => '<p>x</p>', 'delay_days' => 0, 'delay_hours' => 1]);
    AutomationRun::query()->update(['status' => AutomationRun::ACTIVE, 'next_at' => now()]);
    $this->travel(2)->hours();

    expect(qnaSweep())->toBe(0);
    $automation->update(['status' => Automation::ACTIVE]);
    expect(qnaSweep())->toBe(1);
});

it('starts tag automations and filters confirmed ones by tag, language and source', function () {
    $vip = Tag::query()->create(['name' => 'VIP']);
    $old = qnaConfirmed('old@example.com');
    $old->tagWith(['vip']);
    $this->travel(1)->minutes();

    $byTag = qnaAutomation(['name' => 'VIP', 'trigger' => Automation::ON_TAG, 'tag_ids' => [$vip->id]], [[0, 0]]);
    $vipOnly = qnaAutomation(['name' => 'Welcome VIP', 'tag_ids' => [$vip->id], 'locale' => 'en'], [[0, 0]]);

    $sara = qnaConfirmed('sara@example.com', ['locale' => 'en']);
    $sara->tagWith(['vip']);
    qnaConfirmed('plain@example.com');
    Subscriber::query()->create(['email' => 'imported@example.com', 'status' => Subscriber::ACTIVE, 'source' => 'import', 'locale' => 'en'])->tagWith(['vip']);

    qnaPendingWithTag($vip);
    qnaSweep();

    expect(AutomationRun::query()->where('automation_id', $byTag->id)->with('subscriber')->get()->pluck('subscriber.email')->sort()->values()->all())
        ->toBe(['imported@example.com', 'later@example.com', 'sara@example.com'])
        ->and(AutomationRun::query()->where('automation_id', $vipOnly->id)->with('subscriber')->get()->pluck('subscriber.email')->sort()->values()->all())
        ->toBe(['later@example.com', 'sara@example.com']);
});

function qnaPendingWithTag(Tag $tag): void
{
    $later = Subscriber::query()->create(['email' => 'later@example.com', 'status' => Subscriber::PENDING]);
    $later->tags()->attach($tag->id);
    $later->activate();
}

it('gives automation emails the per-minute budget before campaigns', function () {
    $settings = app(Settings::class);
    $settings->set('plugin.qalam-newsletter', ['per_minute' => 2]);
    qnaAutomation(steps: [[0, 0]]);
    qnaConfirmed('a@example.com');
    Subscriber::query()->create(['email' => 'b@example.com', 'status' => Subscriber::ACTIVE, 'source' => 'import']);
    Subscriber::query()->create(['email' => 'c@example.com', 'status' => Subscriber::ACTIVE, 'source' => 'import']);
    $campaign = Campaign::query()->create(['subject' => 'حملة', 'body' => '<p>x</p>', 'status' => Campaign::SENDING, 'started_at' => now(), 'recipients' => 3]);

    expect(qnaPlugin()->sendTick())->toBe(2)
        ->and(qnaSubjects())->toContain('a@example.com: رسالة 1')
        ->and($campaign->fresh()->sent_count)->toBe(1);
});

it('renders every layout right to left for Arabic and left to right for English', function () {
    app(Settings::class)->set('general.logo', 'brand/logo.png');
    $mailer = new Mailer(qnaPlugin());
    $reader = new Subscriber(['email' => 'r@example.com', 'name' => 'ريم', 'token' => str_repeat('a', 48)]);

    foreach (Templates::ALL as $template) {
        $ar = $mailer->campaignHtml(new Campaign(['subject' => 'عدد ديسمبر', 'body' => '<p>مرحباً {name}</p>', 'locale' => 'ar', 'template' => $template]), $reader);
        $en = $mailer->campaignHtml(new Campaign(['subject' => 'December', 'body' => '<p>Hello {name}</p>', 'locale' => 'en', 'template' => $template]), $reader);

        expect($ar)->toContain('<html lang="ar" dir="rtl">')->toContain('<body dir="rtl">')->toContain('text-align:right')->not->toContain('dir="ltr"')->not->toContain('text-align:left')
            ->toContain('مرحباً ريم')->toContain('إلغاء الاشتراك')
            ->and($en)->toContain('<html lang="en" dir="ltr">')->toContain('text-align:left')->not->toContain('dir="rtl"')->not->toContain('text-align:right')->toContain('Unsubscribe');
    }

    $branded = $mailer->campaignHtml(new Campaign(['subject' => 'x', 'body' => '<p>x</p>', 'locale' => 'ar', 'template' => Templates::BRANDED]), $reader);
    $plain = $mailer->campaignHtml(new Campaign(['subject' => 'x', 'body' => '<p>x</p>', 'locale' => 'ar', 'template' => Templates::PLAIN]), $reader);
    $newsletter = $mailer->campaignHtml(new Campaign(['subject' => 'x', 'body' => '<p>x</p>', 'locale' => 'ar', 'template' => Templates::NEWSLETTER]), $reader);

    expect($branded)->toContain('brand/logo.png')->toContain('#0f3d3e')
        ->and($plain)->not->toContain('brand/logo.png')
        ->and($newsletter)->toContain('brand/logo.png')->toContain('وصلتك هذه الرسالة لأنك مشترك');
});

it('previews campaigns and automations and saves steps from the editor', function () {
    $this->actingAs(User::factory()->role('admin')->create());
    $campaign = Campaign::query()->create(['subject' => 'عدد المعاينة', 'body' => '<p>نص المعاينة</p>', 'locale' => 'ar', 'template' => Templates::NEWSLETTER]);

    Livewire::test(ListCampaigns::class)->mountTableAction('preview', $campaign)->assertMountedActionModalSee('نص المعاينة');

    Livewire::test(CreateAutomation::class)
        ->fillForm([
            'name' => 'سلسلة الترحيب',
            'status' => Automation::ACTIVE,
            'trigger' => Automation::ON_CONFIRMED,
            'steps' => [
                ['delay_days' => 0, 'delay_hours' => 0, 'template' => Templates::BRANDED, 'subject' => 'أهلاً', 'body' => '<p>أهلاً بك</p>'],
                ['delay_days' => 2, 'delay_hours' => 0, 'template' => Templates::PLAIN, 'subject' => 'بعد يومين', 'body' => '<p>كيف حالك؟</p>'],
            ],
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    $automation = Automation::query()->sole();
    expect($automation->steps()->pluck('subject')->all())->toBe(['أهلاً', 'بعد يومين'])
        ->and($automation->steps()->pluck('delay_days')->all())->toBe([0, 2]);

    Livewire::test(ListAutomations::class)
        ->mountTableAction('preview', $automation)->assertMountedActionModalSee('كيف حالك؟');

    Livewire::test(ListAutomations::class)
        ->callTableAction('pause', $automation);
    expect($automation->fresh()->status)->toBe(Automation::PAUSED);

    qnaConfirmed('sara@example.com');
    $automation->update(['status' => Automation::ACTIVE]);
    qnaSweep();

    Livewire::test(ListAutomations::class)
        ->mountTableAction('stats', $automation)->assertMountedActionModalSee('أهلاً');
});
