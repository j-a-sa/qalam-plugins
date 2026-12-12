<?php

use App\Models\Post;
use App\Models\User;
use App\Plugins\PluginManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use QalamSaudiBusiness\Config;
use QalamSaudiBusiness\Filament\BusinessPage;
use QalamSaudiBusiness\Saudi;
use Tests\TestCase;

pest()->extend(TestCase::class)->use(RefreshDatabase::class);

beforeEach(function () {
    expect(app(PluginManager::class)->activate('qalam-saudi-business'))->toBe([]);
});

function qsbFill(): void
{
    Config::save([
        'legal_name_ar' => 'شركة جمعة الأعمال',
        'cr_number' => '7001234567',
        'vat_number' => '300000000000003',
        'sbc_url' => 'https://example.com/cert/1',
        'building_number' => '2929',
        'street' => 'طريق الملك فهد',
        'district' => 'العليا',
        'city' => 'الرياض',
        'postal_code' => '12211',
        'additional_number' => '7788',
        'short_address' => 'RRRD2929',
    ]);
}

it('validates Saudi identifiers', function () {
    expect(Saudi::validVat('300000000000003'))->toBeTrue()
        ->and(Saudi::validVat('٣٠٠٠٠٠٠٠٠٠٠٠٠٠٣'))->toBeTrue()
        ->and(Saudi::validVat('310000000000002'))->toBeFalse()
        ->and(Saudi::validCr('1010123456'))->toBeTrue()
        ->and(Saudi::validCr('101012345'))->toBeFalse()
        ->and(Saudi::validShortAddress('rrrd 2929'))->toBeTrue()
        ->and(Saudi::businessLink('http://example.com'))->toBeNull();
});

it('shows legal details and badges in the footer', function () {
    qsbFill();

    $this->get('/')->assertOk()
        ->assertSee('شركة جمعة الأعمال')
        ->assertSee('<bdi dir="ltr">7001234567</bdi>', false)
        ->assertSee('300000000000003')
        ->assertSee('href="https://example.com/cert/1"', false)
        ->assertSee('متجر موثّق')
        ->assertSee('"vatID":"300000000000003"', false)
        ->assertSee('"postalCode":"12211"', false);

    expect(substr_count($this->get('/')->getContent(), '300000000000003</'))->toBe(1);

    Config::save(['footer' => false]);
    $this->get('/')->assertDontSee('qsb-footer', false);
});

it('embeds the national address card in content', function () {
    qsbFill();
    $post = Post::factory()->published()->create([
        'content' => ['type' => 'doc', 'content' => [['type' => 'customBlock', 'attrs' => ['id' => 'qalam-saudi-business', 'config' => ['variant' => 'address']]]]],
    ]);

    $this->get('/blog/'.$post->slug)->assertOk()
        ->assertSee('qsb-card', false)
        ->assertSee('2929 طريق الملك فهد، العليا، الرياض 12211')
        ->assertSee('RRRD2929');
});

it('saves and validates the settings page', function () {
    $this->actingAs(User::factory()->role('admin')->create());

    Livewire::test(BusinessPage::class)
        ->fillForm(['region' => 'saudi', 'vat_number' => '123', 'cr_number' => '7001234567'])
        ->call('save')
        ->assertHasFormErrors(['vat_number']);

    Livewire::test(BusinessPage::class)
        ->fillForm(['region' => 'saudi', 'vat_number' => '300 000 000 000 003', 'cr_number' => '7001234567', 'short_address' => 'rrrd2929'])
        ->call('save')
        ->assertHasNoFormErrors();

    expect(Config::get())->vat_number->toBe('300000000000003')->short_address->toBe('RRRD2929');

    Livewire::test(BusinessPage::class)
        ->fillForm(['region' => 'international', 'tax_id' => 'DE123456789', 'postal_code' => '10115', 'country' => 'Germany'])
        ->call('save')
        ->assertHasNoFormErrors();

    expect(Config::get())->region->toBe('international')->tax_id->toBe('DE123456789');
});

it('keeps sites with Saudi details Saudi and asks new ones first', function () {
    expect(\QalamSaudiBusiness\Config::get()['region'])->toBe('');

    \QalamSaudiBusiness\Config::save(['vat_number' => '300000000000003']);

    expect(\QalamSaudiBusiness\Config::get()['region'])->toBe('saudi')
        ->and(\QalamSaudiBusiness\Business::current()->isSaudi())->toBeTrue();
});

it('uses general details for a business outside Saudi Arabia', function () {
    \QalamSaudiBusiness\Config::save([
        'region' => 'international', 'legal_name_en' => 'Qalam Ltd', 'registration_number' => '12345678', 'tax_id' => 'GB 123 4567 89',
        'street' => '1 High Street', 'address_line_2' => 'Floor 2', 'city' => 'London', 'state' => 'Greater London', 'postal_code' => 'SW1A 1AA', 'country' => 'United Kingdom',
        'vat_number' => '', 'cr_number' => '',
    ]);
    $business = \QalamSaudiBusiness\Business::current();
    $document = $business->document();

    expect($business->isSaudi())->toBeFalse()
        ->and($business->vat())->toBe('GB 123 4567 89')
        ->and($business->cr())->toBe('12345678')
        ->and($business->addressLine())->toBe('1 High Street, Floor 2, London Greater London SW1A 1AA, United Kingdom')
        ->and($document['country'])->toBe('United Kingdom')
        ->and(\QalamSaudiBusiness\Business::documentAddress($document, 'en'))->toContain('SW1A 1AA')->toContain('United Kingdom')
        ->and($business->items()['vat']['label'])->toBe(__('qalam-saudi-business::messages.tax_id'));
});

it('sets the currency for the whole site: SAR for Saudi businesses, the chosen one for others', function () {
    expect(\App\Core\Business\Currency::code())->toBe('SAR');

    \QalamSaudiBusiness\Config::save(['region' => 'international', 'currency' => 'AED']);
    expect(\App\Core\Business\Currency::code())->toBe('AED')
        ->and(\App\Core\Business\AmountInWords::english(1000))->toBe('Ten UAE Dirhams only')
        ->and(\App\Core\Business\Currency::format(1050, 'ar'))->toBe('10.50 د.إ');

    \QalamSaudiBusiness\Config::save(['region' => 'saudi']);
    expect(\App\Core\Business\Currency::code())->toBe('SAR');
});
