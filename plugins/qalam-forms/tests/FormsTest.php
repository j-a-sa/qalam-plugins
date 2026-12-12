<?php

use App\Models\Post;
use App\Models\User;
use App\Plugins\PluginManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use QalamForms\Filament\Resources\Forms\Pages\EditForm;
use QalamForms\Models\Form;
use QalamForms\Models\Submission;
use Tests\TestCase;

pest()->extend(TestCase::class)->use(RefreshDatabase::class);

beforeEach(function () {
    config(['mail.default' => 'array']);
    expect(app(PluginManager::class)->activate('qalam-forms'))->toBe([]);
    $this->form = Form::query()->where('slug', 'contact')->firstOrFail();
});

function qfToken(int $age = 10): string
{
    return Crypt::encryptString((string) (now()->timestamp - $age));
}

function qfPost(array $data, string $slug = 'contact')
{
    return test()->postJson('/qalam-forms/'.$slug, $data + ['_t' => qfToken()]);
}

it('creates a default contact form on activation', function () {
    expect($this->form->fields)->toHaveCount(3)
        ->and(collect($this->form->fields)->pluck('name')->all())->toBe(['name', 'email', 'message']);
});

it('renders forms embedded with the editor block', function () {
    $post = Post::factory()->published()->create([
        'content' => ['type' => 'doc', 'content' => [
            ['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => 'تواصل معنا']]],
            ['type' => 'customBlock', 'attrs' => ['id' => 'qalam-forms-form', 'config' => ['form' => 'contact']]],
        ]],
    ]);

    expect($post->content_html)->toContain('data-qalam-form="contact"');

    $this->get('/blog/'.$post->slug)
        ->assertOk()
        ->assertSee('id="qalam-form-contact"', false)
        ->assertSee('name="email"', false)
        ->assertSee('name="_website"', false);
});

it('stores a valid submission and emails the alert address', function () {
    $this->form->update(['notify_email' => 'team@example.com']);

    qfPost(['name' => 'سارة', 'email' => 'sara@example.com', 'message' => 'أريد عرض سعر'])
        ->assertOk()
        ->assertJson(['ok' => true]);

    $submission = Submission::query()->firstOrFail();
    expect($submission->data['name']['value'])->toBe('سارة')
        ->and($submission->ip_hash)->toHaveLength(64);

    $messages = app('mailer')->getSymfonyTransport()->messages();
    expect($messages)->toHaveCount(1);

    $email = $messages->first()->getOriginalMessage();
    expect($email->getTo()[0]->getAddress())->toBe('team@example.com')
        ->and($email->getReplyTo()[0]->getAddress())->toBe('sara@example.com')
        ->and($email->getTextBody())->toContain('أريد عرض سعر');
});

it('rejects missing and invalid fields', function () {
    qfPost(['name' => 'سارة', 'email' => 'not-an-email', 'message' => ''])
        ->assertStatus(422)
        ->assertJson(['ok' => false]);

    expect(Submission::query()->count())->toBe(0);
});

it('silently drops honeypot, too-fast and token-less submissions', function () {
    qfPost(['name' => 'Bot', 'email' => 'bot@example.com', 'message' => 'spam', '_website' => 'http://spam'])->assertOk();
    $this->postJson('/qalam-forms/contact', ['name' => 'Bot', 'email' => 'bot@example.com', 'message' => 'spam', '_t' => qfToken(0)])->assertOk();
    $this->postJson('/qalam-forms/contact', ['name' => 'Bot', 'email' => 'bot@example.com', 'message' => 'spam'])->assertOk();

    expect(Submission::query()->count())->toBe(0);
});

it('rate limits each visitor', function () {
    for ($i = 0; $i < 5; $i++) {
        qfPost(['name' => 'A', 'email' => 'a@example.com', 'message' => 'm'])->assertOk();
    }

    qfPost(['name' => 'A', 'email' => 'a@example.com', 'message' => 'm'])->assertStatus(429);
});

it('redirects back without JavaScript and shows the success message', function () {
    $this->post('/qalam-forms/contact', ['name' => 'A', 'email' => 'a@example.com', 'message' => 'm', '_t' => qfToken(), '_page' => url('/contact')])
        ->assertRedirect(url('/contact').'?form-sent=contact#qalam-form-contact');
});

it('validates select options and builds slugs', function () {
    $form = Form::query()->create([
        'name' => 'طلب عرض سعر',
        'fields' => [
            ['labels' => ['ar' => 'الخدمة'], 'name' => 'service', 'type' => 'select', 'required' => true, 'options' => "تصميم\nاستضافة"],
        ],
    ]);

    expect($form->slug)->toBe('طلب-عرض-سعر');

    qfPost(['service' => 'برمجة'], $form->slug)->assertStatus(422);
    qfPost(['service' => 'استضافة'], $form->slug)->assertOk();
});

it('shows forms and their submissions only to people who manage customers', function () {
    Submission::query()->create(['form_id' => $this->form->id, 'data' => ['name' => ['label' => 'الاسم', 'value' => 'سارة']]]);

    $this->actingAs(User::factory()->role('admin')->create());
    expect(\QalamForms\Filament\Resources\Forms\FormResource::canViewAny())->toBeTrue()
        ->and(\QalamForms\Filament\Resources\Forms\FormResource::getNavigationBadge())->toBe('1');

    $this->actingAs(User::factory()->role('editor')->create());
    expect(\QalamForms\Filament\Resources\Forms\FormResource::canViewAny())->toBeFalse();

    $this->actingAs(User::factory()->role('author')->create());
    expect(\QalamForms\Filament\Resources\Forms\FormResource::canViewAny())->toBeFalse();
});

it('seeds the default form with translated labels', function () {
    expect($this->form->name)->not->toContain('::')
        ->and(collect($this->form->fields)->pluck('labels')->flatten()->implode(' '))->not->toContain('::');
});

it('normalizes options from a string or an array', function () {
    expect(Form::options("  تصميم \r\n\nاستضافة\n  "))->toBe(['تصميم', 'استضافة'])
        ->and(Form::options([' تصميم ', '', null, 'استضافة', 'تصميم']))->toBe(['تصميم', 'استضافة'])
        ->and(Form::options(null))->toBe([]);
});

it('renders and validates array options the same way', function () {
    $form = Form::query()->create([
        'name' => 'طلب',
        'fields' => [
            ['labels' => ['ar' => 'الخدمة'], 'name' => 'service', 'type' => 'select', 'required' => true, 'options' => [' تصميم ', '', 'استضافة']],
            ['labels' => ['ar' => 'الباقة'], 'name' => 'plan', 'type' => 'radio', 'options' => "أساسي\n\n احترافي "],
        ],
    ]);

    $html = (new \QalamForms\FormRenderer(app(PluginManager::class)->instance('qalam-forms')))->render($form);

    expect($html)->toContain('<option value="تصميم">تصميم</option>')
        ->toContain('<option value="استضافة">استضافة</option>')
        ->toContain('value="احترافي"')
        ->toContain('<legend>الباقة</legend>')
        ->and(substr_count($html, '<option '))->toBe(3);

    qfPost(['service' => 'برمجة'], $form->slug)->assertStatus(422);
    qfPost(['service' => 'تصميم', 'plan' => 'احترافي'], $form->slug)->assertOk();
    qfPost(['service' => 'تصميم', 'plan' => 'ذهبي'], $form->slug)->assertStatus(422);
});

it('lays out half and full width fields', function () {
    $form = Form::query()->create([
        'name' => 'تواصل',
        'fields' => [
            ['labels' => ['ar' => 'الاسم'], 'name' => 'name', 'type' => 'text', 'width' => 'half'],
            ['labels' => ['ar' => 'الجوال'], 'name' => 'phone', 'type' => 'tel', 'width' => 'half'],
            ['labels' => ['ar' => 'الرسالة'], 'name' => 'message', 'type' => 'textarea', 'width' => 'full'],
            ['labels' => ['ar' => 'أخرى'], 'name' => 'other', 'type' => 'text', 'width' => 'bogus'],
        ],
    ]);

    $html = (new \QalamForms\FormRenderer(app(PluginManager::class)->instance('qalam-forms')))->render($form);

    expect(substr_count($html, 'qf-field qf-half'))->toBe(2)
        ->and(substr_count($html, 'qf-field qf-full'))->toBe(2)
        ->and($html)->toContain('@media (min-width:640px)')
        ->toContain('grid-template-columns:repeat(2,minmax(0,1fr))')
        ->toContain('.qalam-form form>.qf-half{grid-column:auto}');
});

it('marks required fields accessibly and styles the button from the theme', function () {
    $html = (new \QalamForms\FormRenderer(app(PluginManager::class)->instance('qalam-forms')))->render($this->form);

    expect($html)->toContain('<span class="qf-required" aria-hidden="true">*</span><span class="qf-sr">')
        ->toContain(__('qalam-forms::messages.required_mark'))
        ->toMatch('/<label for="qf-contact-name">[^<]+<span class="qf-required"/u')
        ->toMatch('/<input id="qf-contact-name"[^>]*required/')
        ->toContain('background:var(--q-primary,#0f3d3e)')
        ->toContain('margin-inline-start:.2em')
        ->not->toContain('margin-left')
        ->not->toContain('margin-right');
});

function qfRender(Form $form, string $locale): string
{
    app()->setLocale($locale);

    return (new \QalamForms\FormRenderer(app(PluginManager::class)->instance('qalam-forms')))->render($form->fresh());
}

function qfMultilingual(): void
{
    app(\App\Core\Settings\Settings::class)->set('general.default_locale', 'ar');
    app(\App\Core\Settings\Settings::class)->set('languages.enabled', ['ar', 'en']);
}

it('renders every visitor-facing text in the visitor language with fallbacks', function () {
    app(\App\Core\Settings\Settings::class)->set('general.default_locale', 'ar');

    $form = Form::query()->create([
        'name' => 'طلب',
        'fields' => [
            ['labels' => ['ar' => 'الخدمة', 'en' => 'Service'], 'name' => 'service', 'type' => 'select', 'required' => true,
                'placeholders' => ['ar' => 'غير مستخدم'], 'helps' => ['ar' => 'اختر خدمة', 'en' => 'Pick a service'],
                'options' => "تصميم\nاستضافة", 'option_labels' => ['en' => "Design\n"]],
            ['labels' => ['ar' => 'الاسم'], 'name' => 'name', 'type' => 'text', 'placeholders' => ['ar' => 'اسمك', 'en' => 'Your name']],
        ],
        'submit_labels' => ['en' => 'Send request'],
        'success_messages' => ['ar' => 'وصل طلبك', 'en' => 'Request received'],
    ]);

    $ar = qfRender($form, 'ar');
    expect($ar)->toContain('<label for="qf-'.$form->slug.'-service">الخدمة')
        ->toContain('<option value="تصميم">تصميم</option>')
        ->toContain('<option value="استضافة">استضافة</option>')
        ->toContain('اختر خدمة')
        ->toContain('placeholder="اسمك"')
        ->toContain('وصل طلبك')
        ->toContain('dir="rtl"')
        ->toContain('name="_locale" value="ar"')
        // No Arabic button text: the built-in one in Arabic.
        ->toContain('>'.__('qalam-forms::messages.send', [], 'ar').'</button>')
        ->not->toContain('Send request');

    $en = qfRender($form, 'en');
    expect($en)->toContain('Service')
        ->toContain('<option value="تصميم">Design</option>')   // translated label, stable value
        ->toContain('<option value="استضافة">استضافة</option>') // no translation: the default-language option
        ->toContain('Pick a service')
        ->toContain('placeholder="Your name"')
        ->toContain('>الاسم')                                   // no English label: default language
        ->toContain('Request received')
        ->toContain('>Send request</button>')
        ->toContain('dir="ltr"')
        ->toContain('name="_locale" value="en"')
        ->not->toContain('وصل طلبك');

    $plain = Form::query()->create(['name' => 'بسيط', 'fields' => [['labels' => ['ar' => 'البريد'], 'name' => 'email', 'type' => 'email', 'helps' => ['ar' => 'لن ننشره']]]]);
    expect(qfRender($plain, 'en'))->toContain('>البريد')->toContain('لن ننشره')->toContain('>'.__('qalam-forms::messages.send', [], 'en').'</button>')
        ->toContain(e(__('qalam-forms::messages.sent', [], 'en')));
});

it('shows the form in English on English pages of a multilingual site', function () {
    qfMultilingual();
    $this->form->update(['submit_labels' => ['ar' => 'أرسل', 'en' => 'Send it']]);

    $post = Post::factory()->published()->create([
        'locale' => 'en',
        'content' => ['type' => 'doc', 'content' => [
            ['type' => 'customBlock', 'attrs' => ['id' => 'qalam-forms-form', 'config' => ['form' => 'contact']]],
        ]],
    ]);

    $this->get('/en/blog/'.$post->slug)->assertOk()
        ->assertSee('>Email', false)
        ->assertSee('>Send it</button>', false)
        ->assertSee('name="_locale" value="en"', false)
        ->assertDontSee('>أرسل</button>', false);
});

it('stores the default-language option whatever language it was submitted in', function () {
    app(\App\Core\Settings\Settings::class)->set('general.default_locale', 'ar');

    $form = Form::query()->create([
        'name' => 'خدمات',
        'fields' => [
            ['labels' => ['ar' => 'الخدمة', 'en' => 'Service'], 'name' => 'service', 'type' => 'select', 'required' => true,
                'options' => "تصميم\nاستضافة", 'option_labels' => ['en' => "Design\nHosting"]],
            ['labels' => ['ar' => 'الباقة', 'en' => 'Plan'], 'name' => 'plan', 'type' => 'radio', 'options' => ['أساسي', 'احترافي'], 'option_labels' => ['en' => ['احترافي' => 'Pro']]],
        ],
    ]);

    expect($form->fresh()->fields[0]['option_labels'])->toBe(['en' => ['تصميم' => 'Design', 'استضافة' => 'Hosting']])
        ->and($form->fresh()->fields[0])->not->toHaveKey('label');

    // The English form posts the stable value…
    qfPost(['service' => 'تصميم', 'plan' => 'احترافي', '_locale' => 'en'], $form->slug)->assertOk();
    // …and a client sending the English label gets it mapped to the same value.
    qfPost(['service' => 'Hosting', 'plan' => 'Pro', '_locale' => 'en'], $form->slug)->assertOk();

    $rows = Submission::query()->orderBy('id')->get();
    expect($rows)->toHaveCount(2)
        ->and($rows[0]->data['service'])->toBe(['label' => 'الخدمة', 'value' => 'تصميم'])
        ->and($rows[0]->data['plan'])->toBe(['label' => 'الباقة', 'value' => 'احترافي'])
        ->and($rows[1]->data['service']['value'])->toBe('استضافة')
        ->and($rows[1]->data['plan']['value'])->toBe('احترافي');

    // Unknown options still fail, with the message in the visitor's language.
    qfPost(['service' => 'Coding', '_locale' => 'en'], $form->slug)->assertStatus(422)
        ->assertJson(['message' => __('qalam-forms::messages.invalid', ['field' => 'Service'], 'en')]);
    qfPost(['service' => 'برمجة'], $form->slug)->assertStatus(422)
        ->assertJson(['message' => __('qalam-forms::messages.invalid', ['field' => 'الخدمة'], 'ar')]);
    // An Arabic visitor cannot pick an option by its English label.
    qfPost(['service' => 'Design', '_locale' => 'ar'], $form->slug)->assertStatus(422);
});

it('answers in the visitor language and keeps alerts in the site language', function () {
    app(\App\Core\Settings\Settings::class)->set('general.default_locale', 'ar');
    $this->form->update(['notify_email' => 'team@example.com', 'success_messages' => ['ar' => 'شكراً', 'en' => 'Thanks!']]);

    qfPost(['name' => 'Sara', 'email' => 'bad', 'message' => '', '_locale' => 'en'])->assertStatus(422)
        ->assertJson(['message' => __('qalam-forms::messages.invalid', ['field' => 'Email'], 'en').' '.__('qalam-forms::messages.required', ['field' => 'Message'], 'en')]);

    qfPost(['name' => 'Sara', 'email' => 'sara@example.com', 'message' => 'Hi', '_locale' => 'en'])->assertOk()->assertJson(['message' => 'Thanks!']);
    qfPost(['name' => 'سارة', 'email' => 'sara@example.com', 'message' => 'مرحبا', '_locale' => 'xx'])->assertOk()->assertJson(['message' => 'شكراً']);

    // Submissions and the alert keep the default-language labels.
    expect(Submission::query()->first()->data['message']['label'])->toBe(__('qalam-forms::messages.default_message', [], 'ar'));
    $email = app('mailer')->getSymfonyTransport()->messages()->first()->getOriginalMessage();
    expect($email->getSubject())->toBe(__('qalam-forms::messages.mail_subject', ['form' => $this->form->name], 'ar'))
        ->and($email->getTextBody())->toContain(__('qalam-forms::messages.default_message', [], 'ar').': Hi');
});

it('seeds the default form in every site language', function () {
    expect($this->form->fields[0]['labels'])->toBe(['ar' => 'الاسم', 'en' => 'Name'])
        ->and($this->form->fields[1]['labels']['en'])->toBe('Email');
});

it('shows one set of texts per language only with multilingual and keeps hidden languages on save', function () {
    $this->actingAs(User::factory()->role('admin')->create());
    app(\App\Core\Settings\Settings::class)->set('general.default_locale', 'ar');

    $form = Form::query()->create([
        'name' => 'طلب',
        'fields' => [
            ['labels' => ['ar' => 'الخدمة', 'en' => 'Service'], 'helps' => ['en' => 'Pick one'], 'name' => 'service', 'type' => 'select', 'required' => true,
                'options' => "تصميم\nاستضافة", 'option_labels' => ['en' => "Design\nHosting"]],
        ],
        'submit_labels' => ['ar' => 'أرسل', 'en' => 'Send'],
        'success_messages' => ['en' => 'Thanks'],
    ]);

    \Livewire\Livewire::test(EditForm::class, ['record' => $form->getKey()])
        ->assertFormFieldExists('submit_labels.ar')
        ->assertFormFieldDoesNotExist('submit_labels.en')
        ->assertFormSet(['submit_labels.ar' => 'أرسل'])
        ->fillForm(['submit_labels' => ['ar' => 'أرسل الطلب'], 'success_messages' => ['ar' => 'شكراً']])
        ->call('save')
        ->assertHasNoFormErrors();

    $form = $form->fresh();
    expect($form->submit_labels)->toBe(['ar' => 'أرسل الطلب', 'en' => 'Send'])
        ->and($form->success_messages)->toBe(['en' => 'Thanks', 'ar' => 'شكراً'])
        ->and($form->fields[0]['labels'])->toBe(['ar' => 'الخدمة', 'en' => 'Service'])
        ->and($form->fields[0]['helps'])->toBe(['en' => 'Pick one'])
        ->and($form->fields[0]['option_labels'])->toBe(['en' => ['تصميم' => 'Design', 'استضافة' => 'Hosting']])
        ->and($form->fields[0]['name'])->toBe('service')
        ->and($form->fields[0]['options'])->toBe("تصميم\nاستضافة");

    qfMultilingual();
    \Livewire\Livewire::test(EditForm::class, ['record' => $form->getKey()])
        ->assertFormFieldExists('submit_labels.en')
        ->assertFormSet(['submit_labels.en' => 'Send', 'success_messages.en' => 'Thanks'])
        ->fillForm(['submit_labels' => ['ar' => 'أرسل الطلب', 'en' => '']])
        ->call('save')
        ->assertHasNoFormErrors();

    // Clearing a visible language really clears it.
    expect($form->fresh()->submit_labels)->toBe(['ar' => 'أرسل الطلب']);
});

it('creates a form with translated fields and options from the dashboard', function () {
    $this->actingAs(User::factory()->role('admin')->create());
    qfMultilingual();

    \Livewire\Livewire::test(\QalamForms\Filament\Resources\Forms\Pages\CreateForm::class)
        ->fillForm([
            'name' => 'استبيان',
            'fields' => [[
                'labels' => ['ar' => 'اللون', 'en' => 'Colour'], 'name' => 'colour', 'type' => 'radio', 'width' => 'full',
                'options' => "أحمر\nأزرق", 'option_labels' => ['en' => "Red\nBlue"],
            ]],
            'submit_labels' => ['en' => 'Vote'],
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    $form = Form::query()->where('name', 'استبيان')->sole();
    expect($form->fields[0])->toMatchArray(['labels' => ['ar' => 'اللون', 'en' => 'Colour'], 'option_labels' => ['en' => ['أحمر' => 'Red', 'أزرق' => 'Blue']]])
        ->and($form->submit_labels)->toBe(['en' => 'Vote'])
        ->and(qfRender($form, 'en'))->toMatch('/value="أزرق"\s*> Blue<\/label>/u');
});

it('only redirects back to this site after a submission', function () {
    $form = \QalamForms\Models\Form::query()->firstOrFail();

    foreach ([url('/').'.evil.example/p', str_replace('://', '://x@', url('/')).'evil.example/', 'https://evil.example/', '/\evil.example'] as $page) {
        $location = $this->post('/qalam-forms/'.$form->slug, ['_website' => 'bot', '_page' => $page])->headers->get('Location');
        expect($location)->toStartWith(url('/'))->not->toContain('evil.example');
    }

    $form->forceFill(['redirect_url' => '/\evil.example'])->save();
    $location = $this->post('/qalam-forms/'.$form->slug, ['_website' => 'bot'])->headers->get('Location');
    expect($location)->not->toContain('evil.example');
});

it('refuses array values for text fields instead of storing them', function () {
    $this->form->update(['notify_email' => 'team@example.com']);

    qfPost(['name' => 'سارة', 'email' => 'sara@example.com', 'message' => ['a' => ['x']]])
        ->assertStatus(422)
        ->assertJson(['ok' => false]);

    expect(Submission::query()->count())->toBe(0);
});

it('adds its messages card and the new messages count to the Qalam dashboard', function () {
    $this->actingAs(\App\Models\User::factory()->role('admin')->create());
    \QalamForms\Models\Submission::query()->create(['form_id' => $this->form->id, 'data' => ['name' => 'سارة']]);
    \QalamForms\Models\Submission::query()->create(['form_id' => $this->form->id, 'data' => ['name' => 'خالد'], 'read_at' => now()]);

    $metric = collect(\App\Plugins\Hooks::applyFilters('dashboard.metrics', []))->firstWhere('key', 'qalam-forms.messages');

    expect($metric['value'])->toBe(2)
        ->and($metric['series'])->toHaveCount(6)
        ->and($metric['attention']['count'])->toBe(1)
        ->and($metric['attention']['text'])->toBe(trans_choice('qalam-forms::messages.dashboard_new', 1, ['count' => 1]));

    $this->actingAs(\App\Models\User::factory()->role('author')->create());
    expect(collect(\App\Plugins\Hooks::applyFilters('dashboard.metrics', []))->firstWhere('key', 'qalam-forms.messages'))->toBeNull();
});

it('accepts an attached CV, keeps it private and lets only customer staff download it', function () {
    \Illuminate\Support\Facades\Storage::fake('local');
    $form = Form::query()->create(['name' => 'وظائف', 'slug' => 'jobs', 'is_active' => true, 'store_submissions' => true, 'fields' => [
        ['name' => 'name', 'labels' => ['ar' => 'الاسم'], 'type' => 'text', 'required' => true],
        ['name' => 'cv', 'labels' => ['ar' => 'السيرة الذاتية'], 'type' => 'file', 'required' => true],
    ]]);
    $pdf = \Illuminate\Http\UploadedFile::fake()->createWithContent('سيرة <b>ذاتية</b>.pdf', "%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF");

    $this->post('/qalam-forms/jobs', ['name' => 'سارة', 'cv' => $pdf, '_t' => qfToken()], ['Accept' => 'application/json'])->assertOk();

    $submission = Submission::query()->where('form_id', $form->id)->sole();
    $path = $submission->data['cv']['file'];
    expect($path)->toStartWith('qalam-forms/'.$form->id.'/')
        ->and($submission->data['cv']['value'])->not->toContain('<')
        ->and(\Illuminate\Support\Facades\Storage::disk('local')->exists($path))->toBeTrue();

    $this->get(route('qalam-forms.file', ['submission' => $submission->id, 'field' => 'cv']))->assertForbidden();
    $this->actingAs(User::factory()->role('editor')->create());
    $this->get(route('qalam-forms.file', ['submission' => $submission->id, 'field' => 'cv']))->assertForbidden();
    $this->actingAs(User::factory()->role('admin')->create());
    $this->get(route('qalam-forms.file', ['submission' => $submission->id, 'field' => 'cv']))->assertOk();

    $submission->delete();
    expect(\Illuminate\Support\Facades\Storage::disk('local')->exists($path))->toBeFalse();
});

it('refuses attachments that are not documents or images, or a PDF that is really something else', function () {
    \Illuminate\Support\Facades\Storage::fake('local');
    Form::query()->create(['name' => 'وظائف', 'slug' => 'jobs', 'is_active' => true, 'store_submissions' => true, 'fields' => [
        ['name' => 'cv', 'labels' => ['ar' => 'السيرة الذاتية'], 'type' => 'file', 'required' => true],
    ]]);

    foreach ([
        \Illuminate\Http\UploadedFile::fake()->createWithContent('shell.php', '<?php echo 1;'),
        \Illuminate\Http\UploadedFile::fake()->createWithContent('cv.pdf', '<html><script>alert(1)</script></html>'),
    ] as $file) {
        $this->post('/qalam-forms/jobs', ['cv' => $file, '_t' => qfToken()], ['Accept' => 'application/json'])->assertStatus(422);
    }

    $this->post('/qalam-forms/jobs', ['_t' => qfToken()], ['Accept' => 'application/json'])->assertStatus(422);
    expect(Submission::query()->count())->toBe(0);
});

it('caps the files one visitor can send in a day, and keeps a file when messages are not stored', function () {
    \Illuminate\Support\Facades\Cache::flush();
    \Illuminate\Support\Facades\Storage::fake('local');
    $form = Form::query()->create(['name' => 'وظائف', 'slug' => 'jobs', 'is_active' => true, 'store_submissions' => false, 'fields' => [
        ['name' => 'cv', 'labels' => ['ar' => 'السيرة الذاتية'], 'type' => 'file', 'required' => true],
    ]]);
    $pdf = fn () => \Illuminate\Http\UploadedFile::fake()->createWithContent('cv.pdf', "%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF");

    for ($i = 0; $i < \QalamForms\Http\SubmitController::UPLOADS_PER_VISITOR; $i++) {
        \Illuminate\Support\Facades\RateLimiter::clear('qalam-forms:'.sha1('127.0.0.1'));
        $this->post('/qalam-forms/jobs', ['cv' => $pdf(), '_t' => qfToken()], ['Accept' => 'application/json'])->assertOk();
    }

    \Illuminate\Support\Facades\RateLimiter::clear('qalam-forms:'.sha1('127.0.0.1'));
    $this->post('/qalam-forms/jobs', ['cv' => $pdf(), '_t' => qfToken()], ['Accept' => 'application/json'])->assertStatus(429);

    expect(Submission::query()->where('form_id', $form->id)->count())->toBe(\QalamForms\Http\SubmitController::UPLOADS_PER_VISITOR);
});

it('removes the files of the messages the daily prune deletes', function () {
    \Illuminate\Support\Facades\Storage::fake('local');
    app(\App\Core\Settings\Settings::class)->set('plugin.qalam-forms', ['keep_days' => 30]);
    \Illuminate\Support\Facades\Storage::disk('local')->put('qalam-forms/old.pdf', 'x');
    \Illuminate\Support\Facades\Storage::disk('local')->put('qalam-forms/new.pdf', 'x');
    $old = Submission::query()->create(['form_id' => $this->form->id, 'data' => ['cv' => ['label' => 'CV', 'file' => 'qalam-forms/old.pdf']]]);
    $old->forceFill(['created_at' => now()->subDays(40)])->saveQuietly();
    Submission::query()->create(['form_id' => $this->form->id, 'data' => ['cv' => ['label' => 'CV', 'file' => 'qalam-forms/new.pdf']]]);

    $schedule = new \Illuminate\Console\Scheduling\Schedule;
    app(PluginManager::class)->instance('qalam-forms')->schedule($schedule);
    collect($schedule->events())->firstWhere('description', 'qalam-forms:prune')->run(app());

    expect(Submission::query()->count())->toBe(1)
        ->and(\Illuminate\Support\Facades\Storage::disk('local')->exists('qalam-forms/old.pdf'))->toBeFalse()
        ->and(\Illuminate\Support\Facades\Storage::disk('local')->exists('qalam-forms/new.pdf'))->toBeTrue();
});

it('refuses form messages the shared spam filter flags', function () {
    expect(app(PluginManager::class)->activate('qalam-captcha'))->toBe([]);
    $settings = app(\App\Core\Settings\Settings::class);
    $settings->set('plugin.qalam-captcha', array_merge((array) $settings->get('plugin.qalam-captcha', []), ['protect_forms' => false, 'spam_filter' => true, 'spam_action' => 'reject', 'spam_blocked_words' => 'casino bonus']));

    qfPost(['name' => 'A', 'email' => 'a@example.com', 'message' => 'Best CASINO BONUS here'])->assertStatus(422);
    expect(Submission::query()->count())->toBe(0);

    qfPost(['name' => 'B', 'email' => 'b@example.com', 'message' => 'I would like a quote'], 'contact')->assertOk();
});
