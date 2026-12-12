<?php

use App\Models\User;
use App\Plugins\PluginManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use QalamForms\Filament\Resources\Forms\Pages\EditForm;
use QalamForms\FormRenderer;
use QalamForms\Models\Form;
use QalamForms\Models\Submission;
use QalamForms\Webhook;
use Tests\TestCase;

pest()->extend(TestCase::class)->use(RefreshDatabase::class);

beforeEach(function () {
    config(['mail.default' => 'array']);
    expect(app(PluginManager::class)->activate('qalam-forms'))->toBe([]);
    app(\App\Core\Settings\Settings::class)->set('plugin.qalam-forms', ['per_minute' => 100]);
    $this->form = Form::query()->create(['name' => 'طلب عرض', 'slug' => 'quote', 'fields' => [
        ['labels' => ['ar' => 'النوع'], 'name' => 'kind', 'type' => 'select', 'options' => "شركة\nفرد", 'required' => true],
        ['labels' => ['ar' => 'اسم الشركة'], 'name' => 'company', 'type' => 'text', 'required' => true, 'show_if_field' => 'kind', 'show_if_operator' => 'equals', 'show_if_value' => 'شركة'],
        ['labels' => ['ar' => 'السجل التجاري'], 'name' => 'cr', 'type' => 'text', 'required' => true, 'show_if_field' => 'company', 'show_if_operator' => 'filled'],
        ['labels' => ['ar' => 'أوافق على التواصل'], 'name' => 'agree', 'type' => 'checkbox'],
        ['labels' => ['ar' => 'الجوال'], 'name' => 'phone', 'type' => 'tel', 'required' => true, 'show_if_field' => 'agree', 'show_if_operator' => 'filled'],
    ]]);
});

function qfcPost(array $data)
{
    return test()->postJson('/qalam-forms/quote', $data + ['_t' => Crypt::encryptString((string) (now()->timestamp - 10))]);
}

it('requires and stores conditional fields only when their condition holds', function () {
    qfcPost(['kind' => 'فرد'])->assertOk();
    expect(Submission::query()->latest('id')->first()->data)->toHaveKey('kind')->not->toHaveKey('company')->not->toHaveKey('cr')->not->toHaveKey('phone');

    qfcPost(['kind' => 'فرد', 'company' => 'لا ينبغي حفظه'])->assertOk();
    expect(Submission::query()->latest('id')->first()->data)->not->toHaveKey('company');

    qfcPost(['kind' => 'شركة'])->assertStatus(422);
    qfcPost(['kind' => 'شركة', 'company' => 'الريشة'])->assertStatus(422);
    qfcPost(['kind' => 'شركة', 'company' => 'الريشة', 'cr' => '1010101010'])->assertOk();
    expect(Submission::query()->latest('id')->first()->data)->toHaveKeys(['company', 'cr']);

    qfcPost(['kind' => 'فرد', 'agree' => '1'])->assertStatus(422);
    qfcPost(['kind' => 'فرد', 'agree' => '1', 'phone' => '0500000000'])->assertOk();
});

it('marks conditional fields for the browser', function () {
    $html = (new FormRenderer(app(PluginManager::class)->instance('qalam-forms')))->render($this->form->fresh());

    expect($html)->toContain('data-qf-if="kind" data-qf-op="equals" data-qf-val="شركة"')
        ->toContain('data-qf-if="company" data-qf-op="filled"')
        ->toContain("form.addEventListener('change', apply)");
});

it('sends signed submissions to the webhook after the response', function () {
    $this->form->update(['webhook_url' => 'https://93.184.215.14/hooks/qalam']);
    $secret = $this->form->fresh()->webhook_secret;
    expect($secret)->toHaveLength(40);
    Http::fake(['93.184.215.14/*' => Http::response(['ok' => true])]);

    qfcPost(['kind' => 'شركة', 'company' => 'الريشة', 'cr' => '1010101010', '_page' => url('/contact')])->assertOk();

    Http::assertSent(function ($request) use ($secret) {
        $body = $request->body();
        $payload = json_decode($body, true);

        return $request->url() === 'https://93.184.215.14/hooks/qalam'
            && $request->header('X-Qalam-Signature')[0] === 'sha256='.hash_hmac('sha256', $request->header('X-Qalam-Timestamp')[0].'.'.$body, $secret)
            && $payload['form'] === ['name' => 'طلب عرض', 'slug' => 'quote']
            && $payload['fields']['company'] === ['label' => 'اسم الشركة', 'value' => 'الريشة']
            && ! isset($payload['fields']['phone'])
            && $payload['page_url'] === url('/contact');
    });
});

it('only calls public HTTPS webhook addresses', function () {
    expect(Webhook::allowed('https://93.184.215.14/x'))->toBeTrue()
        ->and(Webhook::allowed('http://93.184.215.14/x'))->toBeFalse()
        ->and(Webhook::allowed('https://127.0.0.1/x'))->toBeFalse()
        ->and(Webhook::allowed('https://10.0.0.5/x'))->toBeFalse()
        ->and(Webhook::allowed('https://169.254.169.254/latest'))->toBeFalse()
        ->and(Webhook::allowed('https://[::1]/x'))->toBeFalse()
        ->and(Webhook::allowed('https://user:pass@93.184.215.14/x'))->toBeFalse();

    Http::fake();
    expect(Webhook::send('https://192.168.1.10/hook', 's', ['a' => 1]))->toBeFalse();
    Http::assertNothingSent();
});

it('pins the webhook call to the address it checked', function () {
    $pinned = [];
    Http::fake(function ($request, array $options) use (&$pinned) {
        $pinned = $options['curl'][CURLOPT_RESOLVE] ?? [];

        return Http::response(['ok' => true]);
    });

    expect(Webhook::address('https://93.184.215.14:8443/x'))->toBe('93.184.215.14')
        ->and(Webhook::send('https://93.184.215.14:8443/x', 's', ['a' => 1]))->toBeTrue()
        ->and($pinned)->toBe(['93.184.215.14:8443:93.184.215.14']);
});

it('saves conditions and the webhook from the form editor', function () {
    $this->actingAs(User::factory()->role('admin')->create());

    Livewire::test(EditForm::class, ['record' => $this->form->getRouteKey()])
        ->fillForm(['webhook_url' => 'http://insecure.example.com/hook'])
        ->call('save')
        ->assertHasFormErrors(['webhook_url']);

    Livewire::test(EditForm::class, ['record' => $this->form->getRouteKey()])
        ->fillForm(['webhook_url' => 'https://hooks.example.com/qalam'])
        ->call('save')
        ->assertHasNoFormErrors();

    $form = $this->form->fresh();
    expect($form->webhook_url)->toBe('https://hooks.example.com/qalam')
        ->and($form->webhook_secret)->not->toBeEmpty()
        ->and(collect($form->fields)->firstWhere('name', 'company'))->toMatchArray(['show_if_field' => 'kind', 'show_if_value' => 'شركة']);
});
