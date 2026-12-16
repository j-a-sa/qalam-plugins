<?php

use App\Core\Settings\Settings;
use App\Models\User;
use App\Plugins\Hooks;
use App\Plugins\PluginManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use QalamCrm\Crm;
use QalamCrm\Filament\Pages\Pipeline;
use QalamCrm\Filament\Resources\Contacts\ContactResource;
use QalamCrm\Filament\Resources\Contacts\Pages\ViewContact;
use QalamCrm\Models\Activity;
use QalamCrm\Models\Contact;
use QalamCrm\Models\Deal;
use QalamCrm\Models\Task;
use Tests\TestCase;

pest()->extend(TestCase::class)->use(RefreshDatabase::class);

beforeEach(function () {
    config(['mail.default' => 'array']);
    expect(app(PluginManager::class)->activate('qalam-crm'))->toBe([]);
});

function crmForm(array $values): array
{
    $form = (object) ['name' => 'تواصل معنا', 'fields' => [
        ['name' => 'full_name', 'type' => 'text', 'labels' => ['ar' => 'الاسم']],
        ['name' => 'mail', 'type' => 'email', 'labels' => ['ar' => 'البريد']],
        ['name' => 'mobile', 'type' => 'tel', 'labels' => ['ar' => 'الجوال']],
        ['name' => 'message', 'type' => 'textarea', 'labels' => ['ar' => 'الرسالة']],
    ]];
    $data = [];

    foreach (['full_name' => 'الاسم', 'mail' => 'البريد', 'mobile' => 'الجوال', 'message' => 'الرسالة'] as $key => $label) {
        if (isset($values[$key])) {
            $data[$key] = ['label' => $label, 'value' => $values[$key]];
        }
    }

    return [$form, $data];
}

it('adds form senders as leads and keeps one contact per person', function () {
    $created = 0;
    Hooks::action('qalam-crm.contact_created', function () use (&$created) {
        $created++;
    });

    Hooks::doAction('qalam-forms.submitted', ...crmForm(['full_name' => 'نورة القحطاني', 'mail' => 'Noura@Example.com', 'mobile' => '٠٥٥ ١٢٣ ٤٥٦٧', 'message' => 'أريد عرض سعر']));
    Hooks::doAction('qalam-forms.submitted', ...crmForm(['full_name' => 'نورة', 'mail' => 'noura@example.com', 'message' => 'متابعة']));

    $contact = Contact::query()->sole();
    expect($contact)->name->toBe('نورة القحطاني')->email->toBe('noura@example.com')->phone->toBe('0551234567')->stage->toBe('lead')->source->toBe('forms')
        ->and($created)->toBe(1)
        ->and($contact->activities()->count())->toBe(2)
        ->and($contact->activities()->get()->last()->body)->toContain('أرسل نموذج «تواصل معنا»')->toContain('الرسالة: أريد عرض سعر')
        ->and($contact->last_activity_at)->not->toBeNull();

    Hooks::doAction('qalam-forms.submitted', ...crmForm(['full_name' => 'زائر', 'message' => 'بلا بريد']));
    expect(Contact::query()->count())->toBe(1);
});

it('respects the capture settings', function () {
    app(Settings::class)->set('plugin.qalam-crm', ['capture_forms' => false, 'capture_chat' => false]);

    Hooks::doAction('qalam-forms.submitted', ...crmForm(['full_name' => 'سالم', 'mail' => 's@example.com']));
    Hooks::doAction('qalam-chat.handoff', (object) ['id' => 4, 'name' => 'سالم', 'contact' => '+966 55 000 1111']);
    expect(Contact::query()->count())->toBe(0);

    app(Settings::class)->set('plugin.qalam-crm', ['capture_chat' => true]);
    Hooks::doAction('qalam-chat.handoff', (object) ['id' => 4, 'name' => 'سالم', 'contact' => '+966 55 000 1111']);
    expect(Contact::query()->sole())->phone->toBe('+966550001111')->source->toBe('chat')
        ->and(Activity::query()->sole()->link)->toBe(url('/admin/qalam-chat/4'));
});

it('adds people who open support tickets when the help desk is active', function () {
    expect(app(PluginManager::class)->activate('qalam-helpdesk'))->toBe([]);

    $ticket = \QalamHelpdesk\Desk::open(['name' => 'ماجد', 'email' => 'majed@example.com', 'subject' => 'لا يعمل الدفع', 'body' => 'تفاصيل']);

    $contact = Contact::query()->sole();
    expect($contact)->source->toBe('helpdesk')->name->toBe('ماجد')
        ->and($contact->activities()->sole())->kind->toBe('ticket')->body->toContain($ticket->reference)->link->toBe(url('/admin/qalam-helpdesk/'.$ticket->id));
});

it('turns a contact into a customer when a deal is won and records the history', function () {
    $user = User::factory()->role('admin')->create();
    $this->actingAs($user);
    $contact = Contact::query()->create(['name' => 'شركة الأفق', 'email' => 'h@example.com']);
    $won = [];
    Hooks::action('qalam-crm.deal_won', function ($deal) use (&$won) {
        $won[] = $deal->id;
    });

    $deal = Deal::query()->create(['title' => 'موقع جديد', 'contact_id' => $contact->id, 'value' => 25000, 'stage' => 'proposal']);
    expect($deal->closed_at)->toBeNull();

    $deal->update(['stage' => 'won']);
    expect($deal->fresh()->closed_at)->not->toBeNull()->and($contact->fresh()->stage)->toBe('customer')->and($won)->toBe([$deal->id])
        ->and($contact->activities()->where('kind', 'stage')->count())->toBe(2)
        ->and($contact->activities()->first()->body)->toBe('صفقة «موقع جديد»: ربحناها');

    $deal->update(['stage' => 'negotiation']);
    expect($deal->fresh()->closed_at)->toBeNull();
});

it('moves deals on the pipeline and completes tasks from the contact page', function () {
    $admin = User::factory()->role('admin')->create();
    $this->actingAs($admin);
    $contact = Contact::query()->create(['name' => 'ريم', 'email' => 'reem@example.com', 'owner_id' => $admin->id]);
    $deal = Deal::query()->create(['title' => 'باقة سنوية', 'contact_id' => $contact->id, 'value' => 1200]);
    $task = Task::query()->create(['title' => 'اتصال متابعة', 'contact_id' => $contact->id, 'assigned_to' => $admin->id, 'due_at' => now()->subHour()]);

    $this->get(Pipeline::getUrl())->assertOk()->assertSee('باقة سنوية')->assertSee('1,200.00 ر.س');
    Livewire::test(Pipeline::class)->call('move', $deal->id, 'qualified')->call('move', $deal->id, 'nope');
    expect($deal->fresh()->stage)->toBe('qualified');

    $this->get(ContactResource::getUrl('view', ['record' => $contact]))->assertOk()->assertSee('اتصال متابعة')->assertSee('qcrm-late', false)->assertSee('مؤهلة');
    Livewire::test(ViewContact::class, ['record' => $contact->getRouteKey()])->call('completeTask', $task->id);
    expect($task->fresh()->done_at)->not->toBeNull()->and($contact->activities()->where('kind', 'task')->count())->toBe(1);

    Livewire::test(ViewContact::class, ['record' => $contact->getRouteKey()])
        ->callAction('log', ['kind' => 'call', 'body' => 'اتصلت ووافقت على الموعد'])
        ->assertHasNoActionErrors();
    expect($contact->activities()->first())->kind->toBe('call')->user_id->toBe($admin->id);
});

it('shows quotations and invoices sent to the contact', function () {
    expect(app(PluginManager::class)->activate('qalam-saudi-business'))->toBe([])
        ->and(app(PluginManager::class)->activate('qalam-quotations'))->toBe([]);
    $this->actingAs(User::factory()->role('admin')->create());
    $contact = Contact::query()->create(['name' => 'أحمد', 'email' => 'ahmad@example.com']);
    $quote = \QalamQuotations\Models\Quotation::createWithNumber(['customer_name' => 'أحمد', 'customer_email' => 'Ahmad@example.com', 'vat_rate' => 15]);
    \QalamQuotations\Models\Quotation::createWithNumber(['customer_name' => 'غيره', 'customer_email' => 'other@example.com', 'vat_rate' => 15]);

    $documents = Crm::documents($contact);
    expect($documents)->toHaveCount(1)->and($documents[0])->number->toBe($quote->number)->type->toBe('عرض سعر');
    $this->get(ContactResource::getUrl('view', ['record' => $contact]))->assertOk()->assertSee($quote->number);
});

it('emails each team member the tasks due today', function () {
    $sara = User::factory()->role('admin')->create(['email' => 'sara@example.com', 'name' => 'سارة']);
    $omar = User::factory()->role('admin')->create(['email' => 'omar@example.com']);
    Task::query()->create(['title' => 'إرسال العرض', 'assigned_to' => $sara->id, 'due_at' => now()->setTime(11, 0)]);
    Task::query()->create(['title' => 'مهمة متأخرة', 'assigned_to' => $sara->id, 'due_at' => now()->subDays(2)]);
    Task::query()->create(['title' => 'الأسبوع القادم', 'assigned_to' => $omar->id, 'due_at' => now()->addWeek()]);
    Task::query()->create(['title' => 'منجزة', 'assigned_to' => $omar->id, 'due_at' => now(), 'done_at' => now()]);

    expect(Crm::digest())->toBe(1);
    $mail = app('mailer')->getSymfonyTransport()->messages()->first()->getOriginalMessage();
    expect($mail->getTo()[0]->getAddress())->toBe('sara@example.com')->and($mail->getTextBody())->toContain('إرسال العرض')->toContain('مهمة متأخرة')->not->toContain('الأسبوع القادم');

    app(Settings::class)->set('plugin.qalam-crm', ['task_digest' => false]);
    expect(Crm::digest())->toBe(0);
});

it('keeps the CRM for staff who manage customers', function () {
    $admin = User::factory()->role('admin')->create();
    $contact = Contact::query()->create(['name' => 'خالد']);

    foreach (['/admin/qalam-crm', '/admin/qalam-crm/'.$contact->id, '/admin/qalam-crm/create', '/admin/qalam-crm-companies', '/admin/qalam-crm-deals', '/admin/qalam-crm-tasks', '/admin/qalam-crm-pipeline'] as $url) {
        $this->actingAs($admin)->get($url)->assertOk();
    }

    $this->actingAs(User::factory()->role('editor')->create());
    expect(ContactResource::canViewAny())->toBeFalse()->and(Pipeline::canAccess())->toBeFalse();
    expect($this->get('/admin/qalam-crm-pipeline')->status())->not->toBe(200);
});

it('has every message in both languages', function () {
    $ar = require dirname(__DIR__).'/lang/ar/messages.php';
    $en = require dirname(__DIR__).'/lang/en/messages.php';

    expect(array_keys($ar))->toEqualCanonicalizing(array_keys($en));
});

it('lists quotations and invoices only for staff who may open them', function () {
    expect(app(PluginManager::class)->activate('qalam-saudi-business'))->toBe([])
        ->and(app(PluginManager::class)->activate('qalam-quotations'))->toBe([]);
    $support = User::factory()->role('editor')->create();
    $support->givePermissionTo(['customers.manage']);
    $this->actingAs($support);
    $contact = Contact::query()->create(['name' => 'أحمد', 'email' => 'ahmad@example.com']);
    \QalamQuotations\Models\Quotation::createWithNumber(['customer_name' => 'أحمد', 'customer_email' => 'ahmad@example.com', 'vat_rate' => 15]);

    expect(Crm::documents($contact))->toBe([]);
});
