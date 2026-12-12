<?php

use App\Core\Settings\Settings;
use App\Models\User;
use App\Plugins\PluginManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use QalamForms\Filament\Resources\Forms\Pages\CreateForm;
use QalamForms\Filament\Resources\Forms\Pages\EditForm;
use QalamForms\Filament\Resources\Forms\RelationManagers\SubmissionsRelationManager;
use QalamForms\FormRenderer;
use QalamForms\Models\Form;
use QalamForms\Models\Submission;
use QalamForms\Payments\Checkout;
use QalamForms\Payments\FormAttempt;
use QalamForms\Payments\Payments;
use QalamPayments\Providers\Moyasar;
use QalamPayments\Verified;
use Tests\TestCase;

pest()->extend(TestCase::class)->use(RefreshDatabase::class);

const QFP_INVOICE = '8f1c2d3e-4b5a-4c6d-8e7f-9a0b1c2d3e4f';
const QFP_PAYMENT = '1a2b3c4d-5e6f-4a7b-8c9d-0e1f2a3b4c5d';

function qfpPayments(array $values): void
{
    $settings = app(Settings::class);
    $settings->set('plugin.qalam-payments', array_merge((array) $settings->get('plugin.qalam-payments', []), $values));
}

function qfpEnablePayments(): void
{
    expect(app(PluginManager::class)->activate('qalam-saudi-business'))->toBe([])
        ->and(app(PluginManager::class)->activate('qalam-store'))->toBe([])
        ->and(app(PluginManager::class)->activate('qalam-payments'))->toBe([]);
    qfpPayments(['gateway' => 'moyasar', 'moyasar_secret_key' => 'enc:'.Crypt::encryptString('sk_test_moyasar')]);
}

function qfpForm(array $fields, array $payment, array $extra = []): Form
{
    return Form::query()->create(array_merge(['name' => 'تبرع', 'slug' => 'donate', 'fields' => array_merge([
        ['labels' => ['ar' => 'الاسم'], 'name' => 'name', 'type' => 'text', 'required' => true],
        ['labels' => ['ar' => 'البريد'], 'name' => 'email', 'type' => 'email'],
    ], $fields), 'payment' => ['enabled' => true] + $payment, 'notify_email' => 'staff@example.com', 'store_submissions' => false], $extra));
}

function qfpPost(array $data)
{
    return test()->postJson('/qalam-forms/donate', $data + ['name' => 'سارة', 'email' => 'sara@example.com', '_t' => Crypt::encryptString((string) (now()->timestamp - 10))]);
}

function qfpMails(): int
{
    return app('mailer')->getSymfonyTransport()->messages()->count();
}

function qfpInvoice(string $status, int $amount, array $payments = []): array
{
    return ['id' => QFP_INVOICE, 'url' => 'https://checkout.moyasar.com/invoices/8f1c', 'status' => $status, 'amount' => $amount, 'currency' => 'SAR', 'payments' => $payments];
}

function qfpFakeMoyasar(array $invoice): void
{
    $fresh = ! isset(test()->invoice);
    test()->invoice = $invoice;

    if ($fresh) {
        Http::fake([
            Moyasar::API.'/invoices' => fn () => Http::response(test()->invoice, 201),
            Moyasar::API.'/invoices/*' => fn () => Http::response(test()->invoice),
            Moyasar::API.'/payments/*' => fn () => Http::response(['status' => 'refunded', 'refunded' => test()->invoice['amount']]),
            '93.184.215.14/*' => Http::response(['ok' => true]),
        ]);
    }
}

beforeEach(function () {
    config(['mail.default' => 'array']);
    expect(app(PluginManager::class)->activate('qalam-forms'))->toBe([]);
    app(Settings::class)->set('plugin.qalam-forms', ['per_minute' => 100]);
});

describe('with Qalam Payments', function () {
    beforeEach(fn () => qfpEnablePayments());

    it('charges a fixed amount and keeps the submission pending without alerts', function () {
        qfpForm([], ['source' => 'fixed', 'amount' => '150']);

        $response = qfpPost([])->assertOk()->assertJson(['ok' => true]);
        $submission = Submission::query()->sole();

        expect($submission->payment_status)->toBe('pending')
            ->and($submission->amount)->toBe(15000)
            ->and($submission->currency)->toBe('SAR')
            ->and($submission->token)->toHaveLength(40)
            ->and($response->json('redirect'))->toBe(route('qalam-forms.pay', ['submission' => $submission->id, 't' => $submission->token]))
            ->and(qfpMails())->toBe(0);
    });

    it('charges the value of a calculated field worked out on the server', function () {
        qfpForm([
            ['labels' => ['ar' => 'الكمية'], 'name' => 'quantity', 'type' => 'number', 'required' => true],
            ['labels' => ['ar' => 'الإجمالي'], 'name' => 'total', 'type' => 'calculation', 'formula' => '{quantity} * 12.5', 'decimals' => 0],
        ], ['source' => 'field', 'field' => 'total']);

        qfpPost(['quantity' => '3', 'total' => '1'])->assertOk();

        expect(Submission::query()->sole()->amount)->toBe(3750);

        foreach (['2.5', '-3', '1e2'] as $bad) {
            qfpPost(['quantity' => $bad])->assertStatus(422)->assertJson(['message' => __('qalam-forms::messages.whole_number', ['field' => 'الكمية'])]);
        }

        expect(Submission::query()->count())->toBe(1);
    });

    it('takes only whole numbers of 0 or more for a number field the amount comes from', function () {
        qfpForm([
            ['labels' => ['ar' => 'المبلغ'], 'name' => 'gift', 'type' => 'number', 'required' => true],
            ['labels' => ['ar' => 'ملاحظة'], 'name' => 'note', 'type' => 'number'],
        ], ['source' => 'field', 'field' => 'gift']);

        qfpPost(['gift' => '10.5'])->assertStatus(422);
        qfpPost(['gift' => '-50'])->assertStatus(422);
        qfpPost(['gift' => '50', 'note' => '-1.5'])->assertOk();

        expect(Submission::query()->sole()->amount)->toBe(5000);
    });

    it('prices items on the server and refuses tampered items and quantities', function () {
        qfpForm([
            ['labels' => ['ar' => 'المنتجات'], 'name' => 'items', 'type' => 'items', 'options' => "كوب | 45\nقبعة | 30.50\nبلا سعر", 'quantity' => true, 'required' => true],
        ], ['source' => 'field', 'field' => 'items']);

        expect(Payments::items(Form::query()->where('slug', 'donate')->first()->field('items')))->toHaveCount(2);

        qfpPost(['items' => [0 => '2', 1 => '1']])->assertOk();
        $submission = Submission::query()->sole();
        expect($submission->amount)->toBe(12050)
            ->and($submission->data['items']['value'])->toBe('كوب × 2 (90.00), قبعة × 1 (30.50)')
            ->and($submission->data['items']['amount'])->toBe(12050);

        qfpPost(['items' => [5 => '1']])->assertStatus(422);
        qfpPost(['items' => [0 => '101']])->assertStatus(422);
        qfpPost(['items' => [0 => '-1']])->assertStatus(422);
        qfpPost(['items' => [0 => '1.5']])->assertStatus(422);
        qfpPost(['items' => 'كوب'])->assertStatus(422);
        qfpPost(['items' => [0 => '0']])->assertStatus(422);
        expect(Submission::query()->count())->toBe(1);
    });

    it('takes one of each ticked item when quantities are off', function () {
        qfpForm([
            ['labels' => ['ar' => 'المنتجات'], 'name' => 'items', 'type' => 'items', 'options' => "كوب | 45\nقبعة | 30"],
        ], ['source' => 'field', 'field' => 'items']);

        qfpPost(['items' => [1 => '1']])->assertOk();
        qfpPost(['items' => [1 => '2']])->assertStatus(422);

        expect(Submission::query()->sole()->amount)->toBe(3000);
    });

    it('takes a preset or a custom donation inside its limits only', function () {
        qfpForm([
            ['labels' => ['ar' => 'المبلغ'], 'name' => 'gift', 'type' => 'amount', 'presets' => "50\n100", 'custom' => true, 'min' => '10', 'max' => '1000', 'required' => true],
        ], ['source' => 'field', 'field' => 'gift']);

        qfpPost(['gift' => '100'])->assertOk();
        qfpPost(['gift' => 'other', 'gift_other' => '20.5'])->assertOk();
        qfpPost(['gift' => '75'])->assertStatus(422);
        qfpPost(['gift' => 'other', 'gift_other' => '5'])->assertStatus(422)->assertJsonFragment(['message' => __('qalam-forms::messages.amount_range', ['field' => 'المبلغ', 'min' => Payments::format(1000), 'max' => Payments::format(100000)])]);
        qfpPost(['gift' => 'other', 'gift_other' => '2000'])->assertStatus(422);
        qfpPost(['gift' => 'other', 'gift_other' => '1e3'])->assertStatus(422);
        qfpPost([])->assertStatus(422);

        expect(Submission::query()->orderBy('id')->pluck('amount')->all())->toBe([10000, 2050]);

        Form::query()->where('slug', 'donate')->first()->update(['fields' => [['labels' => ['ar' => 'المبلغ'], 'name' => 'gift', 'type' => 'amount', 'presets' => "50\n100"]]]);
        qfpPost(['gift' => 'other', 'gift_other' => '60'])->assertStatus(422);
    });

    it('refuses zero, missing and too small amounts', function () {
        $form = qfpForm([
            ['labels' => ['ar' => 'المنتجات'], 'name' => 'items', 'type' => 'items', 'options' => 'كوب | 45'],
        ], ['source' => 'field', 'field' => 'items']);

        qfpPost([])->assertStatus(422)->assertJsonFragment(['message' => __('qalam-forms::messages.amount_invalid')]);

        $form->update(['payment' => ['enabled' => true, 'source' => 'fixed', 'amount' => '0.50']]);
        qfpPost([])->assertStatus(422);

        $form->update(['payment' => ['enabled' => true, 'source' => 'fixed', 'amount' => '-5']]);
        qfpPost([])->assertStatus(422);

        $form->update(['payment' => ['enabled' => true, 'source' => 'field', 'field' => 'missing']]);
        qfpPost([])->assertStatus(422);

        expect(Submission::query()->count())->toBe(0);
    });

    it('marks the submission paid once the gateway confirms it, then sends the alerts and webhook once', function () {
        qfpForm([], ['source' => 'fixed', 'amount' => '150'], ['webhook_url' => 'https://93.184.215.14/hooks/qalam']);
        $submitted = 0;
        \App\Plugins\Hooks::action('qalam-forms.submitted', function () use (&$submitted) {
            $submitted++;
        });
        qfpFakeMoyasar(qfpInvoice('initiated', 15000));
        $pay = qfpPost([])->json('redirect');
        $submission = Submission::query()->sole();

        $this->get($pay)->assertRedirect('https://checkout.moyasar.com/invoices/8f1c');
        $attempt = FormAttempt::query()->sole();
        expect($attempt->amount)->toBe(15000)
            ->and($attempt->remote_id)->toBe(QFP_INVOICE)
            ->and(\QalamPayments\Attempt::query()->count())->toBe(0);
        Http::assertSent(fn ($request) => $request->url() === Moyasar::API.'/invoices' && $request['amount'] === 15000 && $request['success_url'] === $attempt->returnUrl());

        $this->get($attempt->returnUrl())->assertRedirect(route('qalam-forms.payment', ['submission' => $submission->id, 't' => $submission->token]));
        expect($submission->fresh()->payment_status)->toBe('pending')->and(qfpMails())->toBe(0)->and($submitted)->toBe(0);
        Http::assertNotSent(fn ($request) => str_contains($request->url(), '93.184.215.14'));

        qfpFakeMoyasar(qfpInvoice('paid', 15000, [['id' => QFP_PAYMENT, 'status' => 'paid']]));
        $this->get($attempt->returnUrl())->assertRedirect();
        $this->get($attempt->returnUrl())->assertRedirect();
        expect(Checkout::apply($attempt->fresh(), new Verified('paid', 15000, 'SAR', 'moyasar:again')))->toBe('paid');

        $submission->refresh();
        expect($submission->payment_status)->toBe('paid')
            ->and($submission->paid_at)->not->toBeNull()
            ->and($submission->payment_reference)->toBe('TEST moyasar:'.QFP_PAYMENT)
            ->and($attempt->fresh()->status)->toBe('paid')
            ->and(qfpMails())->toBe(1)
            ->and($submitted)->toBe(1);

        $mail = app('mailer')->getSymfonyTransport()->messages()->first()->getOriginalMessage();
        expect($mail->getSubject())->toBe(__('qalam-forms::messages.mail_subject_paid', ['form' => 'تبرع']))
            ->and($mail->getTextBody())->toContain(Payments::format(15000));

        $hooks = Http::recorded(fn ($request) => str_contains($request->url(), '93.184.215.14'));
        expect($hooks)->not->toBeEmpty()
            ->and(json_decode($hooks->first()[0]->body(), true)['payment'])->toMatchArray(['status' => 'paid', 'amount' => '150.00', 'currency' => 'SAR']);

        $this->get(route('qalam-forms.payment', ['submission' => $submission->id, 't' => $submission->token]))->assertOk()
            ->assertSee(Form::query()->where('slug', 'donate')->first()->successMessage())->assertSee('TEST moyasar:'.QFP_PAYMENT)->assertDontSee(__('qalam-forms::messages.payment_retry'));
        $this->get($pay)->assertRedirect(route('qalam-forms.payment', ['submission' => $submission->id, 't' => $submission->token]));
    });

    it('marks a failed payment and offers to try again without alerts', function () {
        qfpForm([], ['source' => 'fixed', 'amount' => '150']);
        qfpFakeMoyasar(qfpInvoice('failed', 15000));
        $pay = qfpPost([])->json('redirect');
        $submission = Submission::query()->sole();

        $this->get($pay)->assertRedirect();
        $this->get(FormAttempt::query()->sole()->returnUrl())->assertRedirect();

        expect($submission->fresh()->payment_status)->toBe('failed')->and(qfpMails())->toBe(0);
        $this->get(route('qalam-forms.payment', ['submission' => $submission->id, 't' => $submission->token]))->assertOk()
            ->assertSee(__('qalam-forms::messages.payment_failed'))->assertSee(__('qalam-forms::messages.payment_retry'))->assertSee(e($pay), false);

        $this->get($pay)->assertRedirect('https://checkout.moyasar.com/invoices/8f1c');
        expect($submission->fresh()->payment_status)->toBe('pending')->and(FormAttempt::query()->count())->toBe(2);
    });

    it('never marks a payment for another amount as paid', function () {
        qfpForm([], ['source' => 'fixed', 'amount' => '150']);
        qfpFakeMoyasar(qfpInvoice('paid', 100));
        $this->get(qfpPost([])->json('redirect'));
        $attempt = FormAttempt::query()->sole();

        $this->get($attempt->returnUrl())->assertRedirect();

        expect($attempt->fresh()->status)->toBe('mismatch')
            ->and(Submission::query()->sole()->payment_status)->toBe('pending')
            ->and(qfpMails())->toBe(0);
    });

    it('lets the visitor pick mada or a credit card on the site when HyperPay is the gateway', function () {
        qfpPayments(['gateway' => 'hyperpay', 'hyperpay_test' => true, 'hyperpay_token' => 'enc:'.Crypt::encryptString('hp-token'), 'hyperpay_entity_card' => str_repeat('a', 32), 'hyperpay_entity_mada' => str_repeat('b', 32)]);
        qfpForm([], ['source' => 'fixed', 'amount' => '150']);
        Http::fake([\QalamPayments\Providers\HyperPay::TEST.'/v1/checkouts' => Http::response(['id' => 'ABCDEF0123456789.uat01', 'result' => ['code' => '000.200.100']])]);
        $pay = qfpPost([])->json('redirect');

        $this->get($pay)->assertOk()->assertSee(__('qalam-payments::messages.brand_mada'))->assertSee(__('qalam-payments::messages.brand_card'));
        $this->get($pay.'&brand=mada')->assertOk()->assertSee('paymentWidgets.js?checkoutId=ABCDEF0123456789.uat01', false)
            ->assertSee(FormAttempt::query()->sole()->returnUrl(), false)->assertDontSee('/store/order', false);

        expect(FormAttempt::query()->sole()->only(['gateway', 'brand', 'amount']))->toBe(['gateway' => 'hyperpay', 'brand' => 'mada', 'amount' => 15000]);
    });

    it('refuses the payment pages without the submission token', function () {
        qfpForm([], ['source' => 'fixed', 'amount' => '150']);
        qfpPost([]);
        $submission = Submission::query()->sole();

        $this->get(route('qalam-forms.pay', ['submission' => $submission->id, 't' => 'wrong']))->assertNotFound();
        $this->get(route('qalam-forms.payment', ['submission' => $submission->id]))->assertNotFound();
        $this->get(route('qalam-forms.payment.return', ['uuid' => '00000000-0000-4000-8000-000000000000']))->assertNotFound();
    });

    it('settles checkouts that never came back from the scheduler', function () {
        qfpForm([], ['source' => 'fixed', 'amount' => '150']);
        qfpFakeMoyasar(qfpInvoice('initiated', 15000));
        $this->get(qfpPost([])->json('redirect'));
        FormAttempt::query()->update(['created_at' => now()->subMinutes(10)]);

        qfpFakeMoyasar(qfpInvoice('paid', 15000));

        expect(Checkout::reconcile())->toBe(1)
            ->and(Submission::query()->sole()->payment_status)->toBe('paid')
            ->and(qfpMails())->toBe(1);
    });

    it('shows payment status and amount to staff, filters by status and refunds to the card', function () {
        $form = qfpForm([], ['source' => 'fixed', 'amount' => '150']);
        qfpFakeMoyasar(qfpInvoice('paid', 15000, [['id' => QFP_PAYMENT, 'status' => 'paid']]));
        $this->get(qfpPost([])->json('redirect'));
        $this->get(FormAttempt::query()->sole()->returnUrl());
        $paid = Submission::query()->sole();
        qfpPost(['name' => 'خالد']);
        $pending = Submission::query()->latest('id')->first();

        $this->actingAs(User::factory()->role('admin')->create());
        $table = Livewire::test(SubmissionsRelationManager::class, ['ownerRecord' => $form, 'pageClass' => EditForm::class])
            ->assertSee(__('qalam-forms::messages.payment_statuses.paid'))->assertSee(__('qalam-forms::messages.payment_statuses.pending'))
            ->assertSee(Payments::format(15000))
            ->filterTable('payment_status', 'paid')
            ->assertCanSeeTableRecords([$paid])->assertCanNotSeeTableRecords([$pending])
            ->assertActionVisible(\Filament\Actions\Testing\TestAction::make('refund')->table($paid))
            ->callAction(\Filament\Actions\Testing\TestAction::make('refund')->table($paid));

        $table->assertHasNoErrors();
        Http::assertSent(fn ($request) => $request->url() === Moyasar::API.'/payments/'.QFP_PAYMENT.'/refund' && $request['amount'] === 15000);
        expect($paid->fresh()->payment_status)->toBe('refunded')
            ->and(FormAttempt::query()->where('submission_id', $paid->id)->value('status'))->toBe('refunded')
            ->and(Checkout::canRefund($pending))->toBeFalse()
            ->and(Checkout::refund($paid->fresh()))->toBe('unsupported');
    });

    it('renders payment fields and the amount to pay, and saves the payment settings from the editor', function () {
        $form = qfpForm([
            ['labels' => ['ar' => 'المنتجات'], 'name' => 'items', 'type' => 'items', 'options' => 'كوب | 45', 'quantity' => true],
            ['labels' => ['ar' => 'المبلغ'], 'name' => 'gift', 'type' => 'amount', 'presets' => "50\n100", 'custom' => true],
        ], ['source' => 'field', 'field' => 'gift']);

        $html = (new FormRenderer(app(PluginManager::class)->instance('qalam-forms')))->render($form->fresh());
        expect($html)->toContain('name="items[0]"')->toContain('data-qf-price="4500"')
            ->toContain('name="gift" value="100.00"')->toContain('name="gift" value="other"')->toContain('name="gift_other"')
            ->toContain('data-qf-pay="gift"')->toContain(__('qalam-forms::messages.pay_submit'));

        $this->actingAs(User::factory()->role('admin')->create());
        Livewire::test(CreateForm::class)
            ->assertFormFieldVisible('payment.enabled')
            ->fillForm(['name' => 'رسوم', 'fields' => [['labels' => ['ar' => 'الاسم'], 'name' => 'name', 'type' => 'text']], 'payment' => ['enabled' => true, 'source' => 'fixed', 'amount' => 'abc']])
            ->call('create')
            ->assertHasFormErrors(['payment.amount'])
            ->fillForm(['payment' => ['enabled' => true, 'source' => 'fixed', 'amount' => '99.50']])
            ->call('create')
            ->assertHasNoFormErrors();

        expect(Form::query()->where('name', 'رسوم')->first()->payment)->toMatchArray(['enabled' => true, 'source' => 'fixed', 'amount' => '99.50']);
    });
});

it('hides payment fields and refuses submissions while Qalam Payments is not active', function () {
    $form = qfpForm([
        ['labels' => ['ar' => 'المبلغ'], 'name' => 'gift', 'type' => 'amount', 'presets' => "50\n100", 'required' => true],
    ], ['source' => 'field', 'field' => 'gift'], ['store_submissions' => true]);

    expect(Payments::available())->toBeFalse()->and($form->takesPayment())->toBeFalse();

    $html = (new FormRenderer(app(PluginManager::class)->instance('qalam-forms')))->render($form->fresh());
    expect($html)->not->toContain('name="gift"')->not->toContain(__('qalam-forms::messages.amount_to_pay'))->not->toContain(__('qalam-forms::messages.pay_submit'));

    qfpPost([])->assertStatus(503);
    expect(Submission::query()->count())->toBe(0)->and(qfpMails())->toBe(0);

    $this->actingAs(User::factory()->role('admin')->create());
    Livewire::test(EditForm::class, ['record' => $form->getRouteKey()])->assertFormFieldHidden('payment.enabled');
});

it('refuses paid forms when the payments plugin has no gateway set up', function () {
    qfpEnablePayments();
    qfpPayments(['gateway' => 'none']);
    $form = qfpForm([], ['source' => 'fixed', 'amount' => '150']);

    expect($form->takesPayment())->toBeFalse();
    qfpPost([])->assertStatus(503);
    expect(Submission::query()->count())->toBe(0)->and(qfpMails())->toBe(0);
});
