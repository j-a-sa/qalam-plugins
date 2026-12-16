<?php

use App\Models\User;
use App\Plugins\Hooks;
use App\Plugins\PluginManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use QalamContracts\Contracts;
use QalamContracts\Filament\Resources\Contracts\ContractResource;
use QalamContracts\Filament\Resources\Contracts\Pages\ViewContract;
use QalamContracts\Models\Contract;
use Tests\TestCase;

pest()->extend(TestCase::class)->use(RefreshDatabase::class);

beforeEach(function () {
    config(['mail.default' => 'array']);
    expect(app(PluginManager::class)->activate('qalam-contracts'))->toBe([]);
});

function qkContract(array $extra = []): Contract
{
    return Contract::query()->create(array_merge([
        'title' => 'عقد تصميم موقع',
        'client_name' => 'سارة العتيبي',
        'client_email' => 'sara@example.com',
        'client_company' => 'مؤسسة الندى',
        'body' => "## موضوع العقد\nتصميم موقع من خمس صفحات.\n\n<script>alert(1)</script>",
        'locale' => 'ar',
        'valid_until' => now()->addDays(10),
    ], $extra));
}

function qkPng(): string
{
    $image = imagecreatetruecolor(120, 50);
    imagefill($image, 0, 0, imagecolorallocate($image, 255, 255, 255));
    imageline($image, 5, 40, 110, 8, imagecolorallocate($image, 0, 0, 0));
    ob_start();
    imagepng($image);

    return 'data:image/png;base64,'.base64_encode((string) ob_get_clean());
}

function qkMails(): array
{
    return app('mailer')->getSymfonyTransport()->messages()->map(fn ($m) => $m->getOriginalMessage())->all();
}

it('numbers contracts and keeps drafts private', function () {
    $contract = qkContract();

    expect($contract->number)->toBe('CT-'.now()->format('Y').'-0001')->and(qkContract()->number)->toBe('CT-'.now()->format('Y').'-0002')
        ->and($contract->reference)->toMatch('/^K-[A-Z0-9]{8}$/')->and($contract->status)->toBe('draft');

    $this->get($contract->link())->assertNotFound();
    Contracts::send($contract);
    $this->get('/contract/'.$contract->reference.'?k=wrong')->assertNotFound();
    $this->get('/contract/'.$contract->reference)->assertNotFound();
    $this->get($contract->link())->assertOk()->assertSee('تصميم موقع من خمس صفحات')->assertDontSee('<script>alert(1)</script>', false)
        ->assertSee('وقّع العقد')->assertHeader('X-Robots-Tag', 'noindex');
    expect($contract->fresh()->viewed_at)->not->toBeNull();
});

it('emails the client a private link when sent', function () {
    $contract = qkContract();
    Contracts::send($contract);

    $mail = qkMails()[0];
    expect($mail->getTo()[0]->getAddress())->toBe('sara@example.com')
        ->and($mail->getSubject())->toBe('عقد بانتظار توقيعك: عقد تصميم موقع')
        ->and($mail->getTextBody())->toContain($contract->fresh()->link());
});

it('records the signature and freezes the signed version', function () {
    User::factory()->role('admin')->create(['email' => 'owner@example.com']);
    $contract = qkContract();
    Contracts::send($contract);
    $signed = [];
    Hooks::action('qalam-contracts.signed', function ($c) use (&$signed) {
        $signed[] = $c->id;
    });

    $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.7'])->withHeader('User-Agent', 'TestBrowser/1.0')
        ->post('/qalam-contracts/sign/'.$contract->reference, ['k' => $contract->access_key, 'name' => '  سارة   العتيبي ', 'agree' => '1', 'signature' => qkPng()])
        ->assertRedirect($contract->link().'&done=signed');

    $contract->refresh();
    expect($contract)->status->toBe('signed')->signer_name->toBe('سارة العتيبي')->signer_ip->toBe('203.0.113.7')->signer_agent->toBe('TestBrowser/1.0')->signer_email->toBe('sara@example.com')
        ->and($contract->signature)->toStartWith('data:image/png;base64,')
        ->and($contract->signed_hash)->toMatch('/^[a-f0-9]{64}$/')
        ->and($contract->signed_hash)->toBe(Contract::hashOf($contract->snapshot))
        ->and($contract->intact())->toBeTrue()
        ->and($signed)->toBe([$contract->id]);

    $to = collect(qkMails())->map(fn ($m) => $m->getTo()[0]->getAddress())->all();
    expect($to)->toContain('sara@example.com')->toContain('owner@example.com');

    expect(fn () => $contract->update(['body' => 'نص آخر']))->toThrow(LogicException::class)
        ->and(fn () => $contract->delete())->toThrow(LogicException::class)
        ->and(fn () => Contract::query()->whereKey($contract->id)->first()->forceFill(['title' => 'x'])->save())->toThrow(LogicException::class);

    $this->get($contract->link())->assertOk()->assertSee('سجل التوقيع')->assertSee($contract->signed_hash)->assertSee('مطابقة للنسخة الموقَّعة')->assertDontSee('وقّع العقد');
    $this->post('/qalam-contracts/sign/'.$contract->reference, ['k' => $contract->access_key, 'name' => 'شخص آخر', 'agree' => '1'])
        ->assertRedirect($contract->link().'&done=closed');
    expect($contract->fresh()->signer_name)->toBe('سارة العتيبي');
});

it('detects a signed version changed behind its back', function () {
    $contract = qkContract();
    Contracts::send($contract);
    Contracts::sign($contract->fresh(), 'سارة العتيبي', null, '127.0.0.1', 'x');

    \Illuminate\Support\Facades\DB::table('qalam_contracts')->where('id', $contract->id)->update(['body' => 'نص معدّل']);

    expect($contract->fresh()->intact())->toBeFalse();
    $this->get($contract->link())->assertSee('لا تطابق البصمة المسجّلة');
});

it('refuses bad signing attempts', function () {
    $contract = qkContract();
    Contracts::send($contract);
    $url = '/qalam-contracts/sign/'.$contract->reference;

    $this->post($url, ['k' => 'nope', 'name' => 'سارة', 'agree' => '1'])->assertNotFound();
    $this->post($url, ['k' => $contract->access_key, 'name' => 'س', 'agree' => '1'])->assertRedirect($contract->link().'&error=name#sign');
    $this->post($url, ['k' => $contract->access_key, 'name' => 'سارة العتيبي'])->assertRedirect($contract->link().'&error=agree#sign');
    $this->post($url, ['k' => $contract->access_key, 'name' => 'سارة العتيبي', 'agree' => '1', 'signature' => 'data:image/png;base64,'.base64_encode('<?php echo 1;')])
        ->assertRedirect($contract->link().'&error=signature#sign');
    expect($contract->fresh()->status)->toBe('sent');

    $contract->update(['valid_until' => now()->subDay()]);
    $this->post($url, ['k' => $contract->access_key, 'name' => 'سارة العتيبي', 'agree' => '1'])->assertRedirect($contract->link().'&done=closed');
    $this->get($contract->link())->assertSee('انتهت مدة توقيع هذا العقد');
    expect($contract->fresh()->status)->toBe('sent');
});

it('lets the client decline with a reason', function () {
    User::factory()->role('admin')->create(['email' => 'owner@example.com']);
    $contract = qkContract();
    Contracts::send($contract);

    $this->post('/qalam-contracts/decline/'.$contract->reference, ['k' => $contract->access_key, 'reason' => 'السعر مرتفع'])->assertRedirect($contract->link().'&done=declined');

    expect($contract->fresh())->status->toBe('declined')->decline_reason->toBe('السعر مرتفع');
    expect(collect(qkMails())->last()->getTextBody())->toContain('السعر مرتفع');
});

it('serves a PDF copy only with the private key', function () {
    $contract = qkContract();
    Contracts::send($contract);
    Contracts::sign($contract->fresh(), 'سارة العتيبي', qkPng(), '127.0.0.1', 'x');
    $contract->refresh();

    $this->get('/qalam-contracts/pdf/'.$contract->reference.'?k=bad')->assertNotFound();
    $response = $this->get($contract->pdfLink())->assertOk()->assertHeader('Content-Type', 'application/pdf');
    expect(substr((string) $response->getContent(), 0, 4))->toBe('%PDF');
});

it('turns a quotation into a contract and accepts it on signing', function () {
    expect(app(PluginManager::class)->activate('qalam-saudi-business'))->toBe([])
        ->and(app(PluginManager::class)->activate('qalam-quotations'))->toBe([]);
    $quote = \QalamQuotations\Models\Quotation::createWithNumber(['customer_name' => 'ماجد', 'customer_email' => 'Majed@Example.com', 'customer_company' => 'شركة الريان', 'subject_ar' => 'متجر إلكتروني', 'vat_rate' => 15]);
    $quote->items()->create(['name_ar' => 'تصميم', 'quantity' => 1, 'unit_price' => 1000, 'sort' => 0]);
    $quote->recalculate();
    $quote->update(['status' => 'sent']);

    $contract = Contracts::fromQuotation($quote->fresh());
    expect($contract)->client_email->toBe('majed@example.com')->quotation_id->toBe($quote->id)->title->toBe('عقد تنفيذ: متجر إلكتروني')
        ->and($contract->body)->toContain($quote->number)->toContain('شركة الريان')->toContain(number_format($quote->fresh()->total / 100, 2).' ر.س');

    Contracts::send($contract);
    Contracts::sign($contract->fresh(), 'ماجد', null, '127.0.0.1', 'x');
    expect($quote->fresh()->status)->toBe('accepted');
});

it('appears in the CRM documents and history', function () {
    expect(app(PluginManager::class)->activate('qalam-crm'))->toBe([]);
    $contact = \QalamCrm\Models\Contact::query()->create(['name' => 'سارة', 'email' => 'sara@example.com']);
    $contract = qkContract();
    Contracts::send($contract);
    Contracts::sign($contract->fresh(), 'سارة العتيبي', null, '127.0.0.1', 'x');

    $documents = \QalamCrm\Crm::documents($contact);
    expect($documents)->toHaveCount(1)->and($documents[0])->number->toBe($contract->number)->status->toBe('موقَّع')
        ->and($contact->activities()->where('kind', 'document')->sole()->body)->toContain($contract->number);
});

it('runs the admin screens for sales staff only', function () {
    $admin = User::factory()->role('admin')->create();
    $this->actingAs($admin);
    $contract = qkContract();

    $this->get(ContractResource::getUrl())->assertOk()->assertSee($contract->number);
    $this->get(ContractResource::getUrl('create'))->assertOk();
    $this->get(ContractResource::getUrl('view', ['record' => $contract]))->assertOk()->assertSee('تصميم موقع من خمس صفحات');

    Livewire::test(ViewContract::class, ['record' => $contract->getRouteKey()])->callAction('send');
    expect($contract->fresh()->status)->toBe('sent');

    Contracts::sign($contract->fresh(), 'سارة العتيبي', null, '127.0.0.1', 'x');
    $this->get(ContractResource::getUrl('view', ['record' => $contract]))->assertOk()->assertSee('سجل التوقيع')->assertSee('مطابقة للنسخة الموقَّعة');
    $this->get(ContractResource::getUrl('edit', ['record' => $contract]))->assertForbidden();

    $this->actingAs(User::factory()->role('editor')->create());
    expect(ContractResource::canViewAny())->toBeFalse();
});

it('has every message in both languages', function () {
    $ar = require dirname(__DIR__).'/lang/ar/messages.php';
    $en = require dirname(__DIR__).'/lang/en/messages.php';

    expect(array_keys($ar))->toEqualCanonicalizing(array_keys($en));
});

it('keeps images out of the contract so the PDF engine fetches nothing', function () {
    $contract = qkContract(['body' => "## البنود\n![x](http://169.254.169.254/latest/meta-data/)\n\nنص العقد."]);

    expect($contract->html())->toContain('نص العقد')->not->toContain('<img')->not->toContain('169.254.169.254')
        ->and(\App\Core\Documents\Pdf::make('A4', storage_path('framework/cache/qalam-contracts'))->whitelistStreamWrappers)->toBe([]);
});
