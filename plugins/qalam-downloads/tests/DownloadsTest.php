<?php

use App\Models\Post;
use App\Plugins\PluginManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use QalamDownloads\Models\File;
use Tests\TestCase;

pest()->extend(TestCase::class)->use(RefreshDatabase::class);

beforeEach(function () {
    Storage::fake('local');
    expect(app(PluginManager::class)->activate('qalam-downloads'))->toBe([]);
    Storage::disk('local')->put('qalam-downloads/abc.pdf', '%PDF-1.4 test');
});

it('lists files and counts public downloads once per visitor', function () {
    $file = File::query()->create(['title' => 'الكتيب التعريفي', 'category' => 'كتيبات', 'path' => 'qalam-downloads/abc.pdf', 'original_name' => 'brochure.pdf', 'version' => '2']);
    File::query()->create(['title' => 'منتهي', 'path' => 'qalam-downloads/abc.pdf', 'expires_at' => now()->subDay()]);

    $this->get('/downloads')->assertOk()->assertSee('الكتيب التعريفي')->assertSee('PDF')->assertSee('الإصدار 2')->assertDontSee('منتهي');

    $this->get('/download/'.$file->slug)->assertOk()->assertDownload('brochure.pdf');
    $this->get('/download/'.$file->slug)->assertOk();

    expect($file->fresh())->downloads->toBe(1)->size->toBe(13);

    $this->actingAs(\App\Models\User::factory()->role('admin')->create())->get('/admin/qalam-downloads')->assertOk()->assertSee('الكتيب التعريفي');
});

it('protects files with a password', function () {
    $file = File::query()->create(['title' => 'سري', 'path' => 'qalam-downloads/abc.pdf', 'original_name' => 'secret.pdf', 'access' => 'password', 'password' => 'open-sesame']);

    $this->get('/download/'.$file->slug)->assertOk()->assertSee('هذا الملف محمي');
    $this->post('/download/'.$file->slug, ['password' => 'wrong'])->assertStatus(422)->assertSee('كلمة المرور غير صحيحة');
    $this->post('/download/'.$file->slug, ['password' => 'open-sesame'])->assertDownload('secret.pdf');
    $this->get('/download/'.$file->slug)->assertDownload('secret.pdf');

    $file->update(['password' => 'new-secret']);
    $this->get('/download/'.$file->slug)->assertOk()->assertSee('هذا الملف محمي');
});

it('limits files to members and embeds lists in posts', function () {
    expect(app(PluginManager::class)->activate('qalam-memberships'))->toBe([]);
    $file = File::query()->create(['title' => 'للأعضاء', 'path' => 'qalam-downloads/abc.pdf', 'original_name' => 'm.pdf', 'access' => 'members', 'category' => 'خاص']);

    $this->get('/download/'.$file->slug)->assertRedirectContains('/members/login');

    $member = \QalamMemberships\Models\Member::query()->create(['name' => 'م', 'email' => 'm@example.com', 'password' => 'secret-pass', 'status' => 'active']);
    $this->actingAs($member, 'member')->get('/download/'.$file->slug)->assertDownload('m.pdf');

    $post = Post::factory()->published()->create(['content' => ['type' => 'doc', 'content' => [['type' => 'customBlock', 'attrs' => ['id' => 'qalam-downloads', 'config' => ['item' => 'cat:خاص']]]]]]);
    $this->get('/blog/'.$post->slug)->assertSee('للأعضاء')->assertSee('/download/'.rawurlencode($file->slug), false);
});

it('counts downloads with an atomic increment', function () {
    $file = File::query()->create(['title' => 'ملف', 'path' => 'qalam-downloads/abc.pdf', 'original_name' => 'a.pdf']);
    $queries = [];
    \Illuminate\Support\Facades\DB::listen(function ($query) use (&$queries) {
        $queries[] = $query->sql;
    });

    $this->withServerVariables(['REMOTE_ADDR' => '10.0.0.1'])->get('/download/'.$file->slug)->assertOk();
    $this->withServerVariables(['REMOTE_ADDR' => '10.0.0.2'])->get('/download/'.$file->slug)->assertOk();

    expect($file->fresh()->downloads)->toBe(2)
        ->and(collect($queries)->contains(fn ($sql) => preg_match('/"downloads" = "downloads" \+ 1/', $sql)))->toBeTrue();
});

it('asks a protected file for the captcha when a captcha plugin is active', function () {
    $file = File::query()->create(['title' => 'سري', 'path' => 'qalam-downloads/abc.pdf', 'original_name' => 'secret.pdf', 'access' => 'password', 'password' => 'open-sesame']);
    \App\Plugins\Hooks::filter('captcha.widget', fn () => '<div data-test-captcha></div>');
    \App\Plugins\Hooks::filter('captcha.verify', fn () => 'Prove you are human');

    $this->get('/download/'.$file->slug)->assertSee('data-test-captcha', false);
    $this->post('/download/'.$file->slug, ['password' => 'open-sesame'])->assertStatus(422)->assertSee('Prove you are human');
});

it('keeps the visitor language on a multilingual site', function () {
    app(App\Core\Settings\Settings::class)->set('general.default_locale', 'ar');
    app(App\Core\Settings\Settings::class)->set('languages.enabled', ['ar', 'en']);
    expect(app(PluginManager::class)->activate('qalam-memberships'))->toBe([]);
    $file = File::query()->create(['title' => 'Members file', 'path' => 'qalam-downloads/abc.pdf', 'original_name' => 'm.pdf', 'access' => 'members']);
    $open = File::query()->create(['title' => 'Brochure', 'path' => 'qalam-downloads/abc.pdf', 'original_name' => 'b.pdf']);

    $this->get('/en/downloads')->assertOk()->assertSee(url('/en/download/'.$open->slug), false)->assertSee('<link rel="canonical" href="'.url('/en/downloads').'"', false);
    $this->get('/downloads')->assertOk()->assertSee(url('/download/'.$open->slug), false);
    $this->get('/en/download/'.$open->slug)->assertDownload('b.pdf');
    $this->get('/en/download/'.$file->slug)->assertRedirect(url('/en/members/login').'?return='.rawurlencode('/en/download/'.$file->slug));
    $this->get('/download/'.$file->slug)->assertRedirect(url('/members/login').'?return='.rawurlencode('/download/'.$file->slug));
    $this->get('/sitemap.xml')->assertOk()->assertSee('<loc>'.e(url('/en/downloads')).'</loc>', false)->assertSee('<xhtml:link rel="alternate" hreflang="ar" href="'.e(url('/downloads')).'"/>', false);
});
