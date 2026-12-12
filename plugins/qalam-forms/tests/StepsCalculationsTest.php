<?php

use App\Models\User;
use App\Plugins\PluginManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Livewire\Livewire;
use QalamForms\Filament\Resources\Forms\Pages\CreateForm;
use QalamForms\Filament\Resources\Forms\Pages\EditForm;
use QalamForms\Formula;
use QalamForms\FormRenderer;
use QalamForms\Models\Form;
use QalamForms\Models\Submission;
use QalamForms\Templates;
use Tests\TestCase;

pest()->extend(TestCase::class)->use(RefreshDatabase::class);

beforeEach(function () {
    config(['mail.default' => 'array']);
    expect(app(PluginManager::class)->activate('qalam-forms'))->toBe([]);
    app(\App\Core\Settings\Settings::class)->set('plugin.qalam-forms', ['per_minute' => 100]);
    $this->form = Form::query()->create(['name' => 'طلب', 'slug' => 'order', 'fields' => [
        ['labels' => ['ar' => 'بياناتك'], 'name' => 'step-one', 'type' => 'step'],
        ['labels' => ['ar' => 'الاسم'], 'name' => 'name', 'type' => 'text', 'required' => true],
        ['labels' => ['ar' => 'الطلب'], 'name' => 'step-two', 'type' => 'step'],
        ['labels' => ['ar' => 'الباقة'], 'name' => 'package', 'type' => 'select', 'options' => "100\n250", 'required' => true],
        ['labels' => ['ar' => 'الكمية'], 'name' => 'quantity', 'type' => 'number', 'required' => true],
        ['labels' => ['ar' => 'توصيل'], 'name' => 'delivery', 'type' => 'checkbox'],
        ['labels' => ['ar' => 'الإجمالي'], 'name' => 'total', 'type' => 'calculation', 'formula' => '{package} * {quantity} + {delivery} * 25', 'decimals' => 2],
        ['labels' => ['ar' => 'مع الضريبة'], 'name' => 'withvat', 'type' => 'calculation', 'formula' => '{total} * 1.15', 'decimals' => 0],
    ]]);
});

function qfsPost(array $data)
{
    return test()->postJson('/qalam-forms/order', $data + ['_t' => Crypt::encryptString((string) (now()->timestamp - 10))]);
}

it('parses formulas safely and works them out with the usual precedence', function () {
    expect(Formula::evaluate('{a} + {b} * 2', ['a' => 1, 'b' => 3]))->toBe(7.0)
        ->and(Formula::evaluate('({a} + {b}) * 2', ['a' => 1, 'b' => 3]))->toBe(8.0)
        ->and(Formula::evaluate('-{a} - -2', ['a' => 5]))->toBe(-3.0)
        ->and(Formula::evaluate('10 / ({a} - {a})', ['a' => 4]))->toBeNull()
        ->and(Formula::evaluate('{missing} + 1.5', []))->toBe(1.5)
        ->and(Formula::references('{a} * ({b} + {a})'))->toBe(['a', 'b']);

    foreach (['', '{a} +', '* 2', '(1 + 2', '1 + 2)', 'phpinfo()', '{a}{b}', '2 ** 3', '1; system("x")', str_repeat('1+', 200).'1'] as $bad) {
        expect(Formula::valid($bad))->toBeFalse();
    }

    expect(Formula::number('٣٫٥'))->toBe(3.5)->and(Formula::number(true))->toBe(1.0)->and(Formula::number('abc'))->toBe(0.0);
});

it('stores the totals worked out on the server, ignoring numbers sent from the page', function () {
    qfsPost(['name' => 'سارة', 'package' => '250', 'quantity' => '3', 'delivery' => '1', 'total' => '1', 'withvat' => '1'])->assertOk();

    $data = Submission::query()->latest('id')->first()->data;
    expect($data['total'])->toBe(['label' => 'الإجمالي', 'value' => '775.00'])
        ->and($data['withvat']['value'])->toBe('891')
        ->and($data)->not->toHaveKey('step-one')->not->toHaveKey('step-two');

    qfsPost(['name' => 'سارة', 'package' => '100', 'quantity' => 'كثير'])->assertStatus(422);
    qfsPost(['name' => 'سارة', 'package' => '100', 'quantity' => '-3'])->assertStatus(422)->assertJson(['message' => 'أدخل في «الكمية» عدداً صحيحاً من 0 فأكثر.']);
    qfsPost(['name' => 'سارة', 'package' => '100', 'quantity' => '0.5'])->assertStatus(422);
    expect(Submission::query()->count())->toBe(1);
});

it('renders steps with progress and navigation, and calculated outputs', function () {
    $html = (new FormRenderer(app(PluginManager::class)->instance('qalam-forms')))->render($this->form->fresh());

    expect($html)->toContain('data-qf-step="0"')->toContain('data-qf-step="1" hidden')
        ->toContain(__('qalam-forms::messages.step_of', ['step' => 1, 'total' => 2]))
        ->toContain('data-qf-next')->toContain('data-qf-submit hidden')
        ->toContain('data-qf-calc="{package} * {quantity} + {delivery} * 25"')
        ->toContain('<h3 class="qf-step-title">بياناتك</h3>')
        ->not->toContain('name="step-one"')->not->toContain('name="total"');
});

it('offers ready-made templates and refuses invalid formulas in the editor', function () {
    $this->actingAs(User::factory()->role('admin')->create());

    foreach (Templates::KEYS as $key) {
        expect(Templates::get($key))->not->toBeNull();
    }

    $order = Templates::get('order');
    expect(collect($order['fields'])->firstWhere('type', 'calculation')['formula'])->toBe('{package} * {quantity}');

    Livewire::test(CreateForm::class)
        ->fillForm(['template' => 'event'])
        ->assertSchemaStateSet(['name' => __('qalam-forms::messages.templates.event')])
        ->call('create')
        ->assertHasNoFormErrors();
    $created = Form::query()->where('name', __('qalam-forms::messages.templates.event'))->first();
    expect($created)->not->toBeNull()->and(collect($created->fields)->where('type', 'step'))->toHaveCount(2);

    $fields = $this->form->fields;
    $fields[6]['formula'] = '{package} *';
    Livewire::test(EditForm::class, ['record' => $this->form->getRouteKey()])
        ->fillForm(['fields' => $fields])
        ->call('save')
        ->assertHasFormErrors();
});
