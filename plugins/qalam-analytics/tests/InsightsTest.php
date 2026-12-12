<?php

use App\Models\User;
use App\Plugins\PluginManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use QalamAnalytics\Insights\Config;
use QalamAnalytics\Insights\Filament\InsightsPage;
use QalamAnalytics\Insights\Google;
use QalamAnalytics\Insights\Reports;
use Tests\TestCase;

pest()->extend(TestCase::class)->use(RefreshDatabase::class);

beforeEach(function () {
    expect(app(PluginManager::class)->activate('qalam-analytics'))->toBe([]);
    $pem = <<<'PEM'
-----BEGIN PRIVATE KEY-----
MIIEvQIBADANBgkqhkiG9w0BAQEFAASCBKcwggSjAgEAAoIBAQC41axyBDnDwrza
11fdFZ5oT/4+FrCDZ5oCgR/NuTPtNVLtPBRKN1CVYoJNvM09vr9X4rBao7y5BUb8
oXYRfm3nKdGQv8/11njL5teQdNDMB+ZYNxLSh3QnSnUvxXLQqHbpIXWEke95Dsnm
xwJ2SDYbOGnFXR50XFD0RrDKz1YsyPp9QGmKLGXXATm0zdCE9kmIaCFv+gfSy1yf
jw0wUAReVC+8/hh5jQ4b5ArBVpleOg8BMXPIgmw6g+R5O4MC6m3cRMg3jGKDq7wM
qD6hubGYdiSsg3KE5Si0JmzenWcalFNVP4OeC/IY4dFQpJm/5zqKQwI1Y7RTeX3m
sCMC+Ae7AgMBAAECggEABz0hunq9OGl8CVC9uYQ15qfwsRslC+sWy6+lleJW95yg
WXeCOUCJVhBm7LHO5/LR05imh3uPfJTe/tiOozNsYnfveS0fRpArvZtA01Yqhz3C
oQR8fDpJ1kVtlCgLeG3gmlNxIswEW51fUuZ1tjmFxPMkpqd1oIutBU7ExcHxAg1G
X6Bx1+FJhXkmthc1/bZyRz0C2YT2dgAATSbBr6o3VA3rJVS6QJQjS/CYp6MIspzH
KVTAj4+vKklFrV+kvziQzxrKO+YRK4uFeQ1pVFhlFzII3V5356wav4I4u/sKWuBT
l/ieyzusLXBK5ZqDm4jfYBexKjYo0ZOtIadKZrWS4QKBgQD/htxY0oCrmgkggwQX
Z2QmoYpQpoJu9v0PPW8YSLMkUfVgr/nNYyy1RZYI1zveDu5dPdZbZsDPyqW2oDj+
t3fsUEVKJeHYz0FW6oK/a6fJB/hmu7R1RZ5Zq9pzP1k8FGVo8wmZtEGj5a0t7bVi
13u3+9XXi3Fy1ZaxFXd1J8t5rQKBgQC5LUylXVOM4VcqbOiRZKzeHMwNk1w0KG1C
GPFk531THyFQybzrvQlizavWRX9elinfKtQOxok399629ZpxQgHc8RuvZ63BiA/c
w7Q4a33iOM6XkR/Z7NLeXU/OtrHISiNdhUw+6BTWRJR9B7KVqAGgx/hHVQj12TLa
pfVh2qUEBwKBgAiM6birKpUTbXTCDZP+6LIGO8uhFsJBz4wAAUStwhjYCT74BILj
664RKwkWsrEmjMFf/VlHofISFON8jwuu9ftZYEgv5lPL86LF7CQdpRqsAprlcw9t
ifP0NTYgC4tgH1iYsVyMVJn4aIgd6TDqhwBMFAbHar9t+EHqtvmboEptAoGAT6ba
ly7jp2+ubMNX7mJdsVS1uQkv2gehp5LPEtY4JC75x6RfLQ+tH+DUD2Dpfqgc7q+f
c5OWpopqNEzE1/7KilzzyalRJjP+jrlnpfUmus4wnyV/i9/AfIGquIIBSuQI/ks+
FrkBbYEmVfmfqZwQxzX858H+DrIUm9RTDnpcDLUCgYEAhvL2Rzw9UFpyG3U35+a/
AE7FW1zC9jPNeFn0vJclMqNmhBGDOR8sKua9Q/jOfU9+WzqLxcsiJ9OdcUXSLgyu
FFia/MWaEsF9ZLh2/Rt0see9BwYIoH8zwlKipn8R59mVzn8yMwH6t9DJ01AKzj1f
zackZviF/ZCMWr1K/9D0zKo=
-----END PRIVATE KEY-----
PEM;
    $this->publicKey = <<<'PEM'
-----BEGIN PUBLIC KEY-----
MIIBIjANBgkqhkiG9w0BAQEFAAOCAQ8AMIIBCgKCAQEAuNWscgQ5w8K82tdX3RWe
aE/+Phawg2eaAoEfzbkz7TVS7TwUSjdQlWKCTbzNPb6/V+KwWqO8uQVG/KF2EX5t
5ynRkL/P9dZ4y+bXkHTQzAfmWDcS0od0J0p1L8Vy0Kh26SF1hJHveQ7J5scCdkg2
GzhpxV0edFxQ9Eawys9WLMj6fUBpiixl1wE5tM3QhPZJiGghb/oH0stcn48NMFAE
XlQvvP4YeY0OG+QKwVaZXjoPATFzyIJsOoPkeTuDAupt3ETIN4xig6u8DKg+obmx
mHYkrINyhOUotCZs3p1nGpRTVT+DngvyGOHRUKSZv+c6ikMCNWO0U3l95rAjAvgH
uwIDAQAB
-----END PUBLIC KEY-----
PEM;
    $this->account = ['type' => 'service_account', 'client_email' => 'qalam@project.iam.gserviceaccount.com', 'private_key_id' => 'k1', 'private_key' => $pem];
});

function analyticsInsightsFake(): void
{
    Http::fake([
        'oauth2.googleapis.com/token' => Http::response(['access_token' => 'ya29.test', 'expires_in' => 3600]),
        'www.googleapis.com/webmasters/*' => function (Request $r) {
            return Http::response(match ($r['dimensions']) {
                ['date'] => ['rows' => [
                    ['keys' => ['2026-11-02'], 'clicks' => 10, 'impressions' => 200, 'ctr' => 0.05, 'position' => 8.2],
                    ['keys' => ['2026-11-01'], 'clicks' => 30, 'impressions' => 600, 'ctr' => 0.05, 'position' => 7.0],
                ]],
                [] => ['rows' => [['keys' => [], 'clicks' => 40, 'impressions' => 800, 'ctr' => 0.05, 'position' => 7.34]]],
                ['query'] => ['rows' => [['keys' => ['قلم نظام إدارة محتوى'], 'clicks' => 25, 'impressions' => 300, 'ctr' => 0.0833, 'position' => 2.14]]],
                ['page'] => ['rows' => [['keys' => ['https://example.com/blog/qalam'], 'clicks' => 20, 'impressions' => 250, 'ctr' => 0.08, 'position' => 3.0]]],
            });
        },
        'analyticsdata.googleapis.com/*' => function (Request $r) {
            $dimension = $r['dimensions'][0]['name'] ?? null;

            return Http::response(['rows' => match ($dimension) {
                null => [['metricValues' => [['value' => '1234'], ['value' => '1500'], ['value' => '4321'], ['value' => '95.6']]]],
                'date' => [['dimensionValues' => [['value' => '20261101']], 'metricValues' => [['value' => '50'], ['value' => '120']]], ['dimensionValues' => [['value' => '20261102']], 'metricValues' => [['value' => '70'], ['value' => '150']]]],
                'pagePath' => [['dimensionValues' => [['value' => '/blog/qalam']], 'metricValues' => [['value' => '900']]]],
                'sessionSource' => [['dimensionValues' => [['value' => 'google']], 'metricValues' => [['value' => '800']]]],
                'country' => [['dimensionValues' => [['value' => 'Saudi Arabia']], 'metricValues' => [['value' => '1000']]]],
            }]);
        },
    ]);
}

it('signs a valid RS256 service-account JWT', function () {
    $jwt = Google::jwt($this->account, 1_700_000_000);
    [$header, $claims, $signature] = explode('.', $jwt);
    $decode = fn ($v) => base64_decode(strtr($v, '-_', '+/'));

    expect(json_decode($decode($header), true))->toBe(['alg' => 'RS256', 'typ' => 'JWT'])
        ->and(json_decode($decode($claims), true))->toMatchArray(['iss' => 'qalam@project.iam.gserviceaccount.com', 'aud' => Google::TOKEN_URL, 'exp' => 1_700_003_600])
        ->and(openssl_verify($header.'.'.$claims, $decode($signature), $this->publicKey, OPENSSL_ALGO_SHA256))->toBe(1);
});

it('stores credentials encrypted and validates them', function () {
    Config::save(['credentials' => json_encode($this->account), 'search_console_site' => 'https://example.com', 'ga4_property' => 'properties/123456789']);

    expect(Config::get()['credentials'])->not->toContain('PRIVATE KEY')
        ->and(Config::account()['client_email'])->toBe('qalam@project.iam.gserviceaccount.com')
        ->and(Config::site())->toBe('https://example.com/')
        ->and(Config::property())->toBe('123456789')
        ->and(Config::validAccount(['type' => 'authorized_user']))->toBeFalse();

    Config::save(['credentials' => '', 'search_console_site' => 'sc-domain:example.com']);
    expect(Config::account())->not->toBeNull()->and(Config::site())->toBe('sc-domain:example.com');
});

it('builds Search Console and GA4 reports and caches them', function () {
    analyticsInsightsFake();
    Config::save(['credentials' => json_encode($this->account), 'search_console_site' => 'sc-domain:example.com', 'ga4_property' => '123456789']);

    $search = Reports::search(28);
    expect($search)->toMatchArray(['clicks' => 40, 'impressions' => 800, 'ctr' => 5.0, 'position' => 7.3])
        ->and($search['daily'][0]['date'])->toBe('2026-11-01')
        ->and($search['queries'][0])->toBe(['key' => 'قلم نظام إدارة محتوى', 'clicks' => 25, 'impressions' => 300, 'ctr' => 8.3, 'position' => 2.1]);

    $ga = Reports::analytics(7);
    expect($ga)->toMatchArray(['users' => 1234, 'sessions' => 1500, 'views' => 4321, 'duration' => 96])
        ->and($ga['daily'][1])->toBe(['date' => '2026-11-02', 'users' => 70, 'views' => 150])
        ->and($ga['countries'][0])->toBe(['key' => 'Saudi Arabia', 'value' => 1000]);

    Http::assertSent(fn (Request $r) => str_contains($r->url(), 'sites/sc-domain%3Aexample.com/searchAnalytics/query') && $r->hasHeader('Authorization', 'Bearer ya29.test'));
    Http::assertSent(fn (Request $r) => $r->url() === 'https://analyticsdata.googleapis.com/v1beta/properties/123456789:runReport');

    $count = count(Http::recorded());
    Reports::search(28);
    expect(count(Http::recorded()))->toBe($count);
});

it('runs PageSpeed without an account and keeps the last result', function () {
    Http::fake(['www.googleapis.com/pagespeedonline/*' => Http::response([
        'lighthouseResult' => [
            'categories' => ['performance' => ['score' => 0.93]],
            'audits' => ['largest-contentful-paint' => ['displayValue' => '1.8 s', 'score' => 0.95], 'cumulative-layout-shift' => ['displayValue' => '0.02', 'score' => 1]],
        ],
        'loadingExperience' => ['metrics' => ['INTERACTION_TO_NEXT_PAINT' => ['category' => 'FAST']]],
    ])]);

    $this->actingAs(User::factory()->role('admin')->create());
    Livewire::test(InsightsPage::class)
        ->callAction('pagespeed', ['url' => 'https://example.com/', 'strategy' => 'mobile'])
        ->assertHasNoActionErrors();

    expect(Reports::lastPagespeed('mobile'))->toMatchArray(['score' => 93, 'field' => ['inp' => 'FAST']]);
    $this->get(InsightsPage::getUrl())->assertOk()->assertSee('1.8 s')->assertSee(__('qalam-analytics::insights.step1'));
});

it('connects from the page, shows the dashboard and reports Google errors', function () {
    analyticsInsightsFake();
    $this->actingAs(User::factory()->role('admin')->create());

    Livewire::test(InsightsPage::class)
        ->callAction('connect', ['credentials' => '{"type":"user"}'])
        ->assertHasActionErrors(['credentials']);

    Livewire::test(InsightsPage::class)
        ->callAction('connect', ['credentials' => json_encode($this->account), 'search_console_site' => 'sc-domain:example.com', 'ga4_property' => '123456789', 'cache_hours' => 6])
        ->assertHasNoActionErrors();

    $this->get(InsightsPage::getUrl())->assertOk()->assertSee('قلم نظام إدارة محتوى')->assertSee('Saudi Arabia')->assertDontSee('PRIVATE KEY');
});

it('shows Google errors instead of failing', function () {
    Http::fake(['oauth2.googleapis.com/token' => Http::response(['error' => 'invalid_grant', 'error_description' => 'Invalid JWT Signature.'], 400)]);
    Config::save(['credentials' => json_encode($this->account), 'search_console_site' => 'sc-domain:example.com']);
    $this->actingAs(User::factory()->role('admin')->create());

    $this->get(InsightsPage::getUrl())->assertOk()->assertSee('Invalid JWT Signature.')->assertSee(__('qalam-analytics::insights.no_property'));
});

it('limits the dashboard to settings managers', function () {
    $this->actingAs(User::factory()->role('editor')->create());
    expect(InsightsPage::canAccess())->toBeFalse();
    $this->get(InsightsPage::getUrl())->assertForbidden();
});
