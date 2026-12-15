<?php

use App\Models\User;
use App\Plugins\PluginManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use QalamMemberships\Models\Member;
use QalamPortal\Filament\Resources\Files\Pages\ManagePortalFiles;
use QalamPortal\Filament\Resources\Files\PortalFileResource;
use QalamPortal\Models\PortalFile;
use QalamSaudiBusiness\Config as BusinessConfig;
use Tests\TestCase;

pest()->extend(TestCase::class)->use(RefreshDatabase::class);

beforeEach(function () {
    Storage::fake('local');
    $plugins = app(PluginManager::class);
    expect($plugins->activate('qalam-portal'))->not->toBe([]);
    expect($plugins->activate('qalam-memberships'))->toBe([])->and($plugins->activate('qalam-portal'))->toBe([]);
});

function qpMember(string $email = 'noura@example.com', array $extra = []): Member
{
    return Member::query()->create(array_merge(['name' => 'نورة', 'email' => $email, 'password' => 'secret-pass', 'status' => 'active'], $extra));
}

function qpFile(string $email, string $title = 'مخطط الموقع'): PortalFile
{
    $path = PortalFile::DIRECTORY.'/2026/12/'.md5($email.$title).'.pdf';
    Storage::disk('local')->put($path, '%PDF-1.4 test');

    return PortalFile::query()->create(['email' => $email, 'title' => $title, 'path' => $path, 'original_name' => 'plan.pdf', 'size' => 13, 'mime' => 'application/pdf']);
}

function qpBusiness(): void
{
    expect(app(PluginManager::class)->activate('qalam-saudi-business'))->toBe([]);
    BusinessConfig::save(['legal_name_ar' => 'شركة جمعة الأعمال', 'cr_number' => '1010010000', 'vat_number' => '399999999900003', 'building_number' => '2322', 'street' => 'الأمير سلطان', 'district' => 'المربع', 'city' => 'الرياض', 'postal_code' => '23333', 'prices_include_vat' => false]);
}

it('sends visitors to sign in and back to the portal', function () {
    $this->get('/portal')->assertRedirect(url('/members/login').'?return=%2Fportal');
});

it('shows a signed-in client only their own files', function () {
    $noura = qpMember();
    qpMember('other@example.com');
    $mine = qpFile('Noura@Example.com');
    $theirs = qpFile('other@example.com', 'ملف عميل آخر');

    $this->actingAs($noura, 'member')->get('/portal')->assertOk()->assertSee('مخطط الموقع')->assertDontSee('ملف عميل آخر')
        ->assertHeader('X-Robots-Tag', 'noindex');

    $this->get('/qalam-portal/file/'.$mine->id)->assertOk()->assertHeader('X-Content-Type-Options', 'nosniff');
    expect($mine->fresh()->downloaded_at)->not->toBeNull();
    $this->get('/qalam-portal/file/'.$theirs->id)->assertNotFound();
});

it('hides everything until the client confirms their email', function () {
    $member = qpMember(extra: ['email_verified_at' => null]);
    $file = qpFile('noura@example.com');

    $this->actingAs($member, 'member')->get('/portal')->assertOk()->assertSee('أكّد بريدك الإلكتروني أولاً')->assertDontSee('مخطط الموقع');
    $this->get('/qalam-portal/file/'.$file->id)->assertNotFound();
});

it('blocks suspended members and signed-out visitors from downloads', function () {
    $file = qpFile('noura@example.com');
    $this->get('/qalam-portal/file/'.$file->id)->assertNotFound();

    $this->actingAs(qpMember(extra: ['status' => 'suspended']), 'member')->get('/qalam-portal/file/'.$file->id)->assertNotFound();
});

it('lists sent quotations and serves their PDF only to their owner', function () {
    qpBusiness();
    expect(app(PluginManager::class)->activate('qalam-quotations'))->toBe([]);
    $sent = \QalamQuotations\Models\Quotation::createWithNumber(['customer_name' => 'نورة', 'customer_email' => 'NOURA@example.com', 'subject_ar' => 'تصميم الهوية', 'vat_rate' => 15]);
    $sent->items()->create(['name_ar' => 'شعار', 'quantity' => 1, 'unit_price' => 2000, 'sort' => 0]);
    $sent->recalculate();
    $sent->update(['status' => 'sent']);
    $draft = \QalamQuotations\Models\Quotation::createWithNumber(['customer_name' => 'نورة', 'customer_email' => 'noura@example.com', 'subject_ar' => 'مسودة سرية', 'vat_rate' => 15]);
    $other = \QalamQuotations\Models\Quotation::createWithNumber(['customer_name' => 'غيرها', 'customer_email' => 'other@example.com', 'subject_ar' => 'عرض لغيرها', 'vat_rate' => 15]);
    $other->update(['status' => 'sent']);

    $this->actingAs(qpMember(), 'member')->get('/portal')->assertOk()
        ->assertSee('تصميم الهوية')->assertSee('2,300.00 ر.س')->assertDontSee('مسودة سرية')->assertDontSee('عرض لغيرها');

    $pdf = $this->get('/qalam-portal/quotation/'.$sent->id)->assertOk()->assertHeader('Content-Type', 'application/pdf');
    expect(substr((string) $pdf->getContent(), 0, 4))->toBe('%PDF');
    $this->get('/qalam-portal/quotation/'.$draft->id)->assertNotFound();
    $this->get('/qalam-portal/quotation/'.$other->id)->assertNotFound();
});

it('lists issued invoices and never drafts or other clients', function () {
    qpBusiness();
    expect(app(PluginManager::class)->activate('qalam-invoice'))->toBe([]);
    \QalamInvoice\Config::save(['mode' => 'nontax']);
    $make = function (string $email) {
        $invoice = \QalamInvoice\Models\Invoice::query()->create(['vat_rate' => 15, 'customer_name' => 'عميل', 'customer_email' => $email]);
        $invoice->items()->create(['name_ar' => 'خدمة', 'quantity' => 1, 'unit_price' => '100', 'sort' => 0]);
        $invoice->recalculate();

        return $invoice->fresh();
    };
    $issued = \QalamInvoice\Issuer::issue($make('noura@example.com'));
    $draft = $make('noura@example.com');
    $other = \QalamInvoice\Issuer::issue($make('other@example.com'));

    $this->actingAs(qpMember(), 'member')->get('/portal')->assertOk()->assertSee($issued->displayNumber())->assertDontSee($other->displayNumber());

    $this->get('/qalam-portal/invoice/'.$issued->id)->assertOk()->assertHeader('Content-Type', 'application/pdf');
    $this->get('/qalam-portal/invoice/'.$draft->id)->assertNotFound();
    $this->get('/qalam-portal/invoice/'.$other->id)->assertNotFound();
});

it('lists the client contracts with a link to sign', function () {
    expect(app(PluginManager::class)->activate('qalam-contracts'))->toBe([]);
    $contract = \QalamContracts\Models\Contract::query()->create(['title' => 'عقد الصيانة', 'client_name' => 'نورة', 'client_email' => 'noura@example.com', 'body' => 'بنود', 'valid_until' => now()->addWeek()]);
    \QalamContracts\Models\Contract::query()->create(['title' => 'عقد مسودة', 'client_name' => 'نورة', 'client_email' => 'noura@example.com', 'body' => 'بنود']);
    \QalamContracts\Models\Contract::query()->create(['title' => 'عقد لغيرها', 'client_name' => 'س', 'client_email' => 'other@example.com', 'body' => 'بنود', 'status' => 'sent']);
    $contract->update(['status' => 'sent']);

    $this->actingAs(qpMember(), 'member')->get('/portal')->assertOk()->assertSee('عقد الصيانة')->assertSee('راجِع ووقّع')
        ->assertSee(e($contract->fresh()->link()), false)->assertDontSee('عقد مسودة')->assertDontSee('عقد لغيرها');
});

it('adds a portal link to the member account page', function () {
    $this->actingAs(qpMember(), 'member')->get('/members/account')->assertOk()->assertSee('بوابة العملاء')->assertSee(url('/portal'), false);
});

it('lets staff who manage customers share files', function () {
    $admin = User::factory()->role('admin')->create();
    qpMember();
    $this->actingAs($admin)->get(PortalFileResource::getUrl())->assertOk();

    Livewire::test(ManagePortalFiles::class)
        ->callAction('create', ['email' => 'noura@example.com', 'title' => 'العقد الموقّع', 'path' => [UploadedFile::fake()->createWithContent('signed.pdf', "%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF")]])
        ->assertHasNoActionErrors();

    $file = PortalFile::query()->sole();
    expect($file)->email->toBe('noura@example.com')->original_name->toBe('signed.pdf')->uploaded_by->toBe($admin->id)
        ->and($file->path)->toStartWith('qalam-portal/')->and($file->size)->toBeGreaterThan(0);
    Storage::disk('local')->assertExists($file->path);

    $file->delete();
    Storage::disk('local')->assertMissing($file->path);

    $this->actingAs(User::factory()->role('editor')->create());
    expect(PortalFileResource::canViewAny())->toBeFalse();
});

it('has every message in both languages', function () {
    $ar = require dirname(__DIR__).'/lang/ar/messages.php';
    $en = require dirname(__DIR__).'/lang/en/messages.php';

    expect(array_keys($ar))->toEqualCanonicalizing(array_keys($en));
});
