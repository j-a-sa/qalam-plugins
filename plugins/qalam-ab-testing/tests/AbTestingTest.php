<?php

use App\Models\User;
use App\Plugins\Hooks;
use App\Plugins\PluginManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use QalamAbTesting\Ab;
use QalamAbTesting\Filament\Resources\Tests\AbTestResource;
use QalamAbTesting\Filament\Resources\Tests\Pages\ViewAbTest;
use QalamAbTesting\Models\AbTest;
use QalamAbTesting\Models\Visitor;
use Tests\TestCase;

pest()->extend(TestCase::class)->use(RefreshDatabase::class);

beforeEach(function () {
    expect(app(PluginManager::class)->activate('qalam-ab-testing'))->toBe([]);
    $this->test = AbTest::query()->create(['name' => 'صفحة الهبوط', 'page_path' => 'https://example.com/landing/?x=1', 'variant_path' => '/landing-b/', 'goal_type' => 'page', 'goal_path' => '/thank-you', 'split' => 120]);
});

it('normalizes paths and only prints the script while a test runs', function () {
    expect($this->test)->page_path->toBe('/landing')->variant_path->toBe('/landing-b')->split->toBe(95);
    expect(Hooks::applyFilters('head.tags', ''))->not->toContain('qalam_ab');

    $this->test->update(['status' => 'running']);
    $html = Hooks::applyFilters('head.tags', '');
    expect($html)->toContain('qalam_ab')->toContain('"a":"\/landing"')->toContain('location.replace')->toContain('prefixes = [')->toContain('nonce=')
        ->not->toContain('data-qalam-consent');

    $this->actingAs(User::factory()->role('admin')->create());
    expect(Hooks::applyFilters('head.tags', ''))->not->toContain('qalam_ab');
});

it('waits for analytics consent when the cookie consent plugin is active', function () {
    expect(app(PluginManager::class)->activate('qalam-cookie-consent'))->toBe([]);
    $this->test->update(['status' => 'running']);

    expect(Hooks::applyFilters('head.tags', ''))->toContain('type="text/plain" data-qalam-consent="analytics"');
})->skip(fn () => ! is_dir(base_path('plugins/qalam-cookie-consent')), 'cookie consent plugin not synced');

it('counts each visitor once and records page goals', function () {
    $this->test->update(['status' => 'running']);
    $visitor = 'abcdef0123456789';

    $this->post('/qalam-ab/view', ['test' => $this->test->id, 'variant' => 'b', 'visitor' => $visitor])->assertNoContent();
    $this->post('/qalam-ab/view', ['test' => $this->test->id, 'variant' => 'a', 'visitor' => $visitor])->assertNoContent();
    $this->post('/qalam-ab/view', ['test' => $this->test->id, 'variant' => 'c', 'visitor' => '0000000000000000'])->assertNoContent();
    $this->post('/qalam-ab/view', ['test' => $this->test->id, 'variant' => 'a', 'visitor' => 'not-hex'])->assertNoContent();

    $row = Visitor::query()->sole();
    expect($row->variant)->toBe('b')->and($row->visitor)->not->toBe($visitor)->and(strlen($row->visitor))->toBe(64);

    $this->post('/qalam-ab/convert', ['test' => $this->test->id, 'visitor' => $visitor])->assertNoContent();
    $first = $row->fresh()->converted_at;
    expect($first)->not->toBeNull();
    $this->travel(5)->minutes();
    $this->post('/qalam-ab/convert', ['test' => $this->test->id, 'visitor' => $visitor]);
    expect($row->fresh()->converted_at->equalTo($first))->toBeTrue();

    $this->test->update(['status' => 'stopped']);
    $this->post('/qalam-ab/view', ['test' => $this->test->id, 'variant' => 'a', 'visitor' => '1111111111111111']);
    expect(Visitor::query()->count())->toBe(1);
});

it('converts form and order goals from the visitor cookie', function () {
    $form = AbTest::query()->create(['name' => 'نموذج', 'page_path' => '/contact', 'variant_path' => '/contact-b', 'goal_type' => 'form', 'status' => 'running']);
    $this->test->update(['status' => 'running']);
    $visitor = 'fedcba9876543210';
    Ab::view($form->id, 'a', $visitor);
    Ab::view($this->test->id, 'b', $visitor);

    $this->withUnencryptedCookie(Ab::COOKIE, $visitor.'.'.$form->id.'a-'.$this->test->id.'b');
    app()->instance('request', \Illuminate\Http\Request::create('/contact', 'POST', [], [], [], ['HTTP_COOKIE' => Ab::COOKIE.'='.$visitor.'.'.$form->id.'a-'.$this->test->id.'b']));
    Hooks::doAction('qalam-forms.submitted', null, []);

    expect(Visitor::query()->where('test_id', $form->id)->sole()->converted_at)->not->toBeNull()
        ->and(Visitor::query()->where('test_id', $this->test->id)->sole()->converted_at)->toBeNull();
    expect(Ab::parse('bad.1a'))->toBe(['visitor' => null, 'map' => []])->and(Ab::parse($visitor.'.4a-x-7b')['map'])->toBe([4 => 'a', 7 => 'b']);
});

it('compares the two versions with a significance test', function () {
    $rows = [];
    foreach (['a' => [1000, 100], 'b' => [1000, 150]] as $variant => [$n, $c]) {
        for ($i = 0; $i < $n; $i++) {
            $rows[] = ['test_id' => $this->test->id, 'visitor' => hash('sha256', $variant.$i), 'variant' => $variant, 'created_at' => now(), 'converted_at' => $i < $c ? now() : null];
        }
    }
    foreach (array_chunk($rows, 200) as $chunk) {
        Visitor::query()->insert($chunk);
    }

    $r = Ab::results($this->test);
    expect($r['a']['rate'])->toBe(0.1)->and($r['b']['rate'])->toBe(0.15)->and(round($r['uplift'], 2))->toBe(0.5)
        ->and($r['leader'])->toBe('b')->and($r['significant'])->toBeTrue()->and($r['confidence'])->toBeGreaterThan(0.99);

    expect(round(Ab::phi(1.96), 3))->toBe(0.975)->and(round(Ab::phi(0), 3))->toBe(0.5);

    $small = AbTest::query()->create(['name' => 'صغير', 'page_path' => '/x', 'variant_path' => '/y', 'goal_type' => 'order']);
    Visitor::query()->insert([['test_id' => $small->id, 'visitor' => hash('sha256', '1'), 'variant' => 'a', 'created_at' => now(), 'converted_at' => null], ['test_id' => $small->id, 'visitor' => hash('sha256', '2'), 'variant' => 'b', 'created_at' => now(), 'converted_at' => now()]]);
    expect(Ab::results($small))->enough->toBeFalse()->significant->toBeFalse()->uplift->toBeNull()->leader->toBe('b');

    $even = AbTest::query()->create(['name' => 'متعادل', 'page_path' => '/p', 'variant_path' => '/q', 'goal_type' => 'form']);
    Visitor::query()->insert([['test_id' => $even->id, 'visitor' => hash('sha256', '3'), 'variant' => 'b', 'created_at' => now(), 'converted_at' => null]]);
    expect(Ab::results($even)['leader'])->toBeNull();
});

it('runs the admin screens', function () {
    $this->actingAs(User::factory()->role('admin')->create());

    foreach (['/admin/qalam-ab-testing', '/admin/qalam-ab-testing/create', '/admin/qalam-ab-testing/'.$this->test->id, '/admin/qalam-ab-testing/'.$this->test->id.'/edit'] as $url) {
        $this->get($url)->assertOk();
    }

    Livewire::test(ViewAbTest::class, ['record' => $this->test->getRouteKey()])->callAction('start');
    expect($this->test->fresh())->status->toBe('running')->started_at->not->toBeNull();
    Ab::view($this->test->id, 'a', 'abcdef0123456789');

    $this->get(AbTestResource::getUrl('view', ['record' => $this->test]))->assertSee('النسخة A')->assertSee('/landing-b');

    Livewire::test(ViewAbTest::class, ['record' => $this->test->getRouteKey()])->callAction('stop', ['winner' => 'b']);
    expect($this->test->fresh())->status->toBe('stopped')->winner->toBe('b');

    Livewire::test(ViewAbTest::class, ['record' => $this->test->getRouteKey()])->callAction('reset');
    expect(Visitor::query()->count())->toBe(0);

    $this->actingAs(User::factory()->role('author')->create());
    expect(AbTestResource::canViewAny())->toBeFalse();
});

it('has every message in both languages', function () {
    $ar = require dirname(__DIR__).'/lang/ar/messages.php';
    $en = require dirname(__DIR__).'/lang/en/messages.php';

    expect(array_keys($ar))->toEqualCanonicalizing(array_keys($en));
});
