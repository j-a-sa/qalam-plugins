<?php

use App\Models\Post;
use App\Models\User;
use App\Plugins\PluginManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Livewire\Livewire;
use QalamMemberships\Access;
use QalamMemberships\Filament\Resources\Members\Pages\ListMembers;
use QalamMemberships\Models\Member;
use QalamMemberships\Models\Plan;
use QalamMemberships\Models\Rule;
use QalamMemberships\Notifications\ResetPassword;
use QalamMemberships\Notifications\VerifyEmail;
use QalamMemberships\Plugin;
use Tests\TestCase;

pest()->extend(TestCase::class)->use(RefreshDatabase::class);

beforeEach(function () {
    config(['mail.default' => 'array']);
    app(App\Core\Settings\Settings::class)->set(App\Filament\Widgets\FirstSteps::TEST_MAIL_KEY, true);
    expect(app(PluginManager::class)->activate('qalam-memberships'))->toBe([]);
    $this->free = Plan::query()->create(['name' => 'مجانية', 'is_free' => true, 'sort' => 1]);
    $this->gold = Plan::query()->create(['name' => 'ذهبية', 'is_free' => false, 'price' => '49 ريال', 'duration_days' => 30, 'sort' => 2]);
});

function qmWords(int $count): string
{
    return implode(' ', array_map(fn ($i) => 'كلمة'.$i, range(1, $count)));
}

it('signs up on a free plan and signs in', function () {
    $this->get('/members/join')->assertOk()->assertSee('ذهبية')->assertSee('name="_token"', false);

    Notification::fake();
    $this->post('/members/join', ['name' => 'سارة', 'email' => 'Sara@Example.com', 'password' => 'secret-pass', 'password_confirmation' => 'secret-pass', 'plan' => $this->free->id])
        ->assertRedirect(url('/members/login'))
        ->assertSessionHas('qalam_members_status');

    $member = Member::query()->sole();
    expect($member)->email->toBe('sara@example.com')->status->toBe('active')
        ->and($member->isVerified())->toBeFalse()
        ->and($this->isAuthenticated('member'))->toBeFalse();
    Notification::assertSentTo($member, VerifyEmail::class);

    $this->post('/members/login', ['email' => 'sara@example.com', 'password' => 'secret-pass'])->assertSessionHasErrors('email');
    expect($this->isAuthenticated('member'))->toBeFalse();

    $link = VerifyEmail::url($member);
    $this->get(str_replace(sha1('sara@example.com'), sha1('other@example.com'), $link))->assertRedirect(url('/members/login'))->assertSessionHasErrors('email');
    $this->get($link)->assertRedirect(url('/members/login'))->assertSessionHas('qalam_members_status', __('qalam-memberships::messages.verify_password'));
    expect($member->refresh()->isVerified())->toBeFalse()->and($this->isAuthenticated('member'))->toBeFalse();

    $this->post('/members/login', ['email' => 'sara@example.com', 'password' => 'wrong-pass'])->assertSessionHasErrors('email');
    expect($member->refresh()->isVerified())->toBeFalse();
    $this->post('/members/login', ['email' => 'sara@example.com', 'password' => 'secret-pass'])->assertRedirect(url('/members/account'));
    expect($member->refresh()->isVerified())->toBeTrue()
        ->and($member->isActive())->toBeTrue()
        ->and($this->isAuthenticated('member'))->toBeTrue();

    $this->post('/members/logout');
    $this->get($link)->assertRedirect(url('/members/login'))->assertSessionHas('qalam_members_status', __('qalam-memberships::messages.verify_already'));
    expect($this->isAuthenticated('member'))->toBeFalse();
    $this->post('/members/login', ['email' => 'sara@example.com', 'password' => 'secret-pass']);

    $this->get('/members/account')->assertOk()->assertSee('مجانية')->assertSee('فعّالة');
    $this->post('/members/logout')->assertRedirect(url('/'));

    $this->post('/members/login', ['email' => 'sara@example.com', 'password' => 'wrong'])->assertSessionHasErrors('email');
    $this->post('/members/login', ['email' => 'sara@example.com', 'password' => 'secret-pass', 'return' => '/blog/x'])->assertRedirect(url('/blog/x'));
});

it('keeps paid plans pending until staff activate them', function () {
    $this->post('/members/join', ['name' => 'علي', 'email' => 'ali@example.com', 'password' => 'secret-pass', 'password_confirmation' => 'secret-pass', 'plan' => $this->gold->id]);
    $member = Member::query()->sole();
    expect($member->status)->toBe('pending')->and($member->isActive())->toBeFalse();

    $this->actingAs(User::factory()->role('admin')->create());
    Livewire::test(ListMembers::class)->callTableAction('activate', $member, ['plan_id' => $this->gold->id])->assertHasNoTableActionErrors();

    $member->refresh();
    expect($member->isActive())->toBeTrue()->and((int) round(now()->diffInDays($member->expires_at, true)))->toBe(30);

    $this->travel(31)->days();
    expect(Plugin::expire())->toBe(1)->and($member->fresh()->status)->toBe('expired');
});

it('hides protected posts and sections from visitors', function () {
    $post = Post::factory()->published()->create([
        'content' => ['type' => 'doc', 'content' => [
            ['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => qmWords(80)]]],
            ['type' => 'customBlock', 'attrs' => ['id' => 'qalam-members-only', 'config' => ['text' => 'سر الصنعة', 'plans' => [$this->gold->id]]]],
        ]],
    ]);
    $open = Post::factory()->published()->create([
        'content' => ['type' => 'doc', 'content' => [['type' => 'customBlock', 'attrs' => ['id' => 'qalam-members-only', 'config' => ['text' => 'قسم للأعضاء', 'plans' => []]]]]],
    ]);
    Rule::query()->create(['post_id' => $post->id, 'plan_ids' => [$this->gold->id]]);
    Access::flush();

    $this->get('/blog/'.$post->slug)->assertOk()->assertSee('كلمة60')->assertDontSee('كلمة61')->assertSee('هذا المحتوى متاح للأعضاء فقط')->assertDontSee('سر الصنعة');
    $this->get('/blog/'.$open->slug)->assertOk()->assertDontSee('قسم للأعضاء')->assertDontSee('data-qalam-members', false);

    $freeMember = Member::query()->create(['name' => 'م', 'email' => 'f@example.com', 'password' => 'secret-pass', 'plan_id' => $this->free->id, 'status' => 'active']);
    $this->actingAs($freeMember, 'member');
    Access::flush();
    $this->get('/blog/'.$post->slug)->assertSee('هذا المحتوى متاح لخطة عضوية أعلى')->assertDontSee('كلمة61');
    $this->get('/blog/'.$open->slug)->assertSee('قسم للأعضاء');

    $goldMember = Member::query()->create(['name' => 'ذ', 'email' => 'g@example.com', 'password' => 'secret-pass', 'plan_id' => $this->gold->id, 'status' => 'active']);
    $this->actingAs($goldMember, 'member');
    Access::flush();
    $this->get('/blog/'.$post->slug)->assertSee('كلمة80')->assertSee('سر الصنعة');
});

it('hides the post instead of showing it when the members-only check fails', function () {
    $post = Post::factory()->published()->create(['content' => ['type' => 'doc', 'content' => [['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => 'نص خاص بالأعضاء فقط']]]]]]);
    Rule::query()->create(['post_id' => $post->id, 'plan_ids' => [$this->gold->id]]);
    Access::flush();

    // Break the rule lookup, as a database fault would.
    \Illuminate\Support\Facades\Schema::drop('qalam_member_rules');

    foreach ([1, 2] as $attempt) {
        $this->get('/blog/'.$post->slug)->assertOk()
            ->assertDontSee('نص خاص بالأعضاء فقط')
            ->assertSee('هذا المحتوى غير متاح مؤقتاً');
    }

    // The plugin stays active (not switched off by safe mode), so the gate keeps working.
    expect(\Illuminate\Support\Facades\DB::table('plugins')->where('slug', 'qalam-memberships')->value('status'))->toBe('active');
});

it('keeps members-only text out of search, the feed and automatic summaries', function () {
    app(\App\Core\Settings\Settings::class)->set('plugin.qalam-memberships', ['teaser_words' => 0]);
    $post = Post::factory()->published()->create(['excerpt' => null, 'content' => ['type' => 'doc', 'content' => [['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => 'افتتاحية zqxsecretword نص']]]]]]);
    Rule::query()->create(['post_id' => $post->id, 'plan_ids' => [$this->gold->id]]);
    Access::flush();

    $this->get('/search?q=zqxsecretword')->assertOk()->assertDontSee($post->title);
    $this->get('/feed')->assertOk()->assertDontSee('zqxsecretword');
    $this->get('/blog/'.$post->slug)->assertOk()->assertDontSee('zqxsecretword');
});

it('signs other devices out after a password change', function () {
    $member = Member::query()->create(['name' => 'م', 'email' => 'pw@example.com', 'password' => 'old-password-1', 'plan_id' => $this->free->id, 'status' => 'active']);
    $this->post('/members/login', ['email' => 'pw@example.com', 'password' => 'old-password-1']);
    $this->get('/members/account')->assertOk();

    // The password changes elsewhere (reset link or another device): this session no longer counts.
    $member->forceFill(['password' => 'new-password-2'])->save();
    app('auth')->forgetGuards(); // a real next request starts with a fresh guard
    $this->get('/members/account')->assertRedirect(url('/members/login'));
});

it('resets forgotten passwords', function () {
    Notification::fake();
    $member = Member::query()->create(['name' => 'سارة', 'email' => 'sara@example.com', 'password' => 'old-password', 'status' => 'active']);

    $this->post('/members/forgot', ['email' => 'sara@example.com'])->assertSessionHas('qalam_members_status');
    Notification::assertSentTo($member, ResetPassword::class);

    $token = Password::broker('qalam_members')->createToken($member);
    $this->get('/members/reset/'.$token.'?email=sara@example.com')->assertOk()->assertSee($token);
    $this->post('/members/reset', ['token' => $token, 'email' => 'sara@example.com', 'password' => 'new-password', 'password_confirmation' => 'new-password'])
        ->assertRedirect(url('/members/login'));

    expect(\Illuminate\Support\Facades\Hash::check('new-password', $member->fresh()->password))->toBeTrue();
});

it('protects every translation of a members-only post', function () {
    $post = Post::factory()->published()->create(['translation_group' => '01JTESTGROUP0000000000000A', 'content' => ['type' => 'doc', 'content' => [['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => qmWords(80)]]]]]]);
    $copy = Post::factory()->published()->create(['translation_group' => '01JTESTGROUP0000000000000A', 'content' => ['type' => 'doc', 'content' => [['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => qmWords(80)]]]]]]);
    Rule::query()->create(['post_id' => $post->id, 'plan_ids' => []]);

    $this->get('/blog/'.$copy->slug)->assertOk()->assertSee('qalam-members-locked', false)->assertDontSee('كلمة61');
});

it('does not grant a paid plan to an active member who merely requests it', function () {
    $post = Post::factory()->published()->create(['content' => ['type' => 'doc', 'content' => [['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => qmWords(80)]]]]]]);
    Rule::query()->create(['post_id' => $post->id, 'plan_ids' => [$this->gold->id]]);
    $member = Member::query()->create(['name' => 'م', 'email' => 'f@example.com', 'password' => 'secret-pass', 'plan_id' => $this->free->id, 'status' => 'active']);
    $this->actingAs($member, 'member');

    $this->post('/members/account/plan', ['plan' => $this->gold->id])->assertSessionHas('qalam_members_status');

    $member->refresh();
    expect((int) $member->plan_id)->toBe($this->free->id)
        ->and($member->status)->toBe('active')
        ->and((int) $member->requested_plan_id)->toBe($this->gold->id);

    Access::flush();
    $this->get('/blog/'.$post->slug)->assertOk()->assertDontSee('كلمة61');
    $this->get('/members/account')->assertOk()->assertSee('الخطة المطلوبة')->assertSee('ذهبية');

    $this->actingAs(User::factory()->role('admin')->create());
    Livewire::test(ListMembers::class)->callTableAction('approve_request', $member)->assertHasNoTableActionErrors();

    $member->refresh();
    expect((int) $member->plan_id)->toBe($this->gold->id)
        ->and($member->requested_plan_id)->toBeNull()
        ->and($member->isActive())->toBeTrue()
        ->and((int) round(now()->diffInDays($member->expires_at, true)))->toBe(30);

    $this->actingAs($member, 'member');
    Access::flush();
    $this->get('/blog/'.$post->slug)->assertSee('كلمة80');
});

it('switches free plans immediately and clears pending requests', function () {
    $member = Member::query()->create(['name' => 'م', 'email' => 'f@example.com', 'password' => 'secret-pass', 'plan_id' => null, 'status' => 'pending', 'requested_plan_id' => $this->gold->id]);
    $this->actingAs($member, 'member');

    $this->post('/members/account/plan', ['plan' => $this->free->id]);

    $member->refresh();
    expect((int) $member->plan_id)->toBe($this->free->id)->and($member->status)->toBe('active')->and($member->requested_plan_id)->toBeNull();
});

it('keeps suspended members signed out and suspended', function () {
    $post = Post::factory()->published()->create(['content' => ['type' => 'doc', 'content' => [['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => qmWords(80)]]]]]]);
    Rule::query()->create(['post_id' => $post->id, 'plan_ids' => []]);
    $member = Member::query()->create(['name' => 'م', 'email' => 's@example.com', 'password' => 'secret-pass', 'plan_id' => $this->gold->id, 'status' => 'suspended']);

    $this->post('/members/login', ['email' => 's@example.com', 'password' => 'secret-pass'])
        ->assertSessionHasErrors(['email' => __('qalam-memberships::messages.suspended_login')]);
    expect($this->isAuthenticated('member'))->toBeFalse();

    // An existing session of a member suspended later counts as signed out.
    $this->actingAs($member, 'member');
    Access::flush();
    expect(Access::member())->toBeNull();
    $this->get('/blog/'.$post->slug)->assertOk()->assertDontSee('كلمة61');
    $this->get('/members/account')->assertRedirect(url('/members/login'));

    // Choosing a free plan must not lift the suspension.
    $this->post('/members/account/plan', ['plan' => $this->free->id])->assertForbidden();
    $member->activate($this->free, selfService: true);
    expect($member->fresh()->status)->toBe('suspended')->and((int) $member->fresh()->plan_id)->toBe($this->gold->id);

    // Staff can still reactivate.
    $member->activate($this->free);
    expect($member->fresh()->status)->toBe('active');
});

it('approves only the plan request shown in the confirmation', function () {
    $silver = Plan::query()->create(['name' => 'فضية', 'is_free' => false, 'duration_days' => 30, 'sort' => 3]);
    $member = Member::query()->create(['name' => 'م', 'email' => 'f@example.com', 'password' => 'secret-pass', 'plan_id' => $this->free->id, 'status' => 'active', 'requested_plan_id' => $silver->id]);
    $this->actingAs(User::factory()->role('admin')->create());

    $page = Livewire::test(ListMembers::class)->mountTableAction('approve_request', $member);
    $member->forceFill(['requested_plan_id' => $this->gold->id])->save();
    $page->callMountedTableAction();

    $member->refresh();
    expect((int) $member->plan_id)->toBe($this->free->id)
        ->and((int) $member->requested_plan_id)->toBe($this->gold->id)
        ->and($member->approveRequest($silver->id))->toBeFalse()
        ->and($member->approveRequest($this->gold->id))->toBeTrue()
        ->and((int) $member->fresh()->plan_id)->toBe($this->gold->id);
});

it('never lifts a suspension through a plan request', function () {
    $member = Member::query()->create(['name' => 'م', 'email' => 's2@example.com', 'password' => 'secret-pass', 'plan_id' => $this->free->id, 'status' => 'active', 'requested_plan_id' => $this->gold->id]);
    $this->actingAs(User::factory()->role('admin')->create());

    Livewire::test(ListMembers::class)->callTableAction('suspend', $member);
    expect($member->fresh()->status)->toBe('suspended')
        ->and($member->fresh()->requested_plan_id)->toBeNull();

    // A request that reached the row some other way is still refused.
    $member->refresh()->forceFill(['requested_plan_id' => $this->gold->id])->save();
    expect($member->approveRequest($this->gold->id))->toBeFalse()
        ->and($member->fresh()->status)->toBe('suspended')
        ->and((int) $member->fresh()->plan_id)->toBe($this->free->id);
});

it('keeps reset tokens away from analytics and referrers', function () {
    $member = Member::query()->create(['name' => 'سارة', 'email' => 'sara@example.com', 'password' => 'old-password', 'status' => 'active']);
    $token = Password::broker('qalam_members')->createToken($member);

    $this->get('/members/reset/'.$token.'?email=sara@example.com')->assertOk()->assertHeader('Referrer-Policy', 'no-referrer');
    expect(request()->attributes->get('qalam.sensitive'))->toBeTrue();
});

it('gives each free trial plan once, even after switching to another plan and back', function () {
    $trialA = Plan::query()->create(['name' => 'تجربة أ', 'is_free' => true, 'duration_days' => 7, 'sort' => 3]);
    $trialB = Plan::query()->create(['name' => 'تجربة ب', 'is_free' => true, 'duration_days' => 7, 'sort' => 4]);
    $member = Member::query()->create(['name' => 'م', 'email' => 't@example.com', 'password' => 'secret-pass', 'status' => 'pending']);
    $this->actingAs($member, 'member');

    $this->post('/members/account/plan', ['plan' => $trialA->id]);
    $this->post('/members/account/plan', ['plan' => $trialB->id]);
    $expires = $member->fresh()->expires_at;

    $this->post('/members/account/plan', ['plan' => $trialA->id])->assertSessionHasErrors('plan');

    expect((int) $member->fresh()->plan_id)->toBe($trialB->id)
        ->and($member->fresh()->expires_at->equalTo($expires))->toBeTrue()
        ->and($member->fresh()->hasUsedFreePlan($trialA))->toBeTrue();

    $this->post('/members/account/plan', ['plan' => $this->free->id]);
    expect((int) $member->fresh()->plan_id)->toBe($this->free->id);
});

it('lets sites turn email confirmation off, and a password reset confirms the email', function () {
    app(App\Core\Settings\Settings::class)->set('plugin.qalam-memberships', ['verify_email' => false]);
    $this->post('/members/join', ['name' => 'علي', 'email' => 'ali@example.com', 'password' => 'secret-pass', 'password_confirmation' => 'secret-pass'])
        ->assertRedirect(url('/members/account'));
    expect(Member::query()->sole()->isVerified())->toBeFalse()->and($this->isAuthenticated('member'))->toBeTrue();

    $member = Member::query()->create(['name' => 'م', 'email' => 'm@example.com', 'password' => 'old-password', 'status' => 'active', 'email_verified_at' => null]);
    $token = Password::broker('qalam_members')->createToken($member);
    $this->post('/members/reset', ['token' => $token, 'email' => 'm@example.com', 'password' => 'new-password', 'password_confirmation' => 'new-password']);
    expect($member->refresh()->isVerified())->toBeTrue();
});

it('never signs anyone in from a confirmation link alone', function () {
    Notification::fake();
    $this->post('/members/join', ['name' => 'مهاجم', 'email' => 'attacker@example.com', 'password' => 'attacker-pass', 'password_confirmation' => 'attacker-pass']);
    $link = VerifyEmail::url(Member::query()->sole());
    $this->post('/members/logout');

    $this->get($link)->assertRedirect(url('/members/login'));
    expect($this->isAuthenticated('member'))->toBeFalse()->and(Member::query()->sole()->isVerified())->toBeFalse();
});

it('does not ask for confirmation while the site cannot send mail', function () {
    app(App\Core\Settings\Settings::class)->set(App\Filament\Widgets\FirstSteps::TEST_MAIL_KEY, false);
    $this->post('/members/join', ['name' => 'علي', 'email' => 'ali@example.com', 'password' => 'secret-pass', 'password_confirmation' => 'secret-pass'])
        ->assertRedirect(url('/members/account'));
    expect($this->isAuthenticated('member'))->toBeTrue()->and(Member::query()->sole()->isVerified())->toBeFalse();
});

it('lets staff confirm an email or resend the link', function () {
    Notification::fake();
    $member = Member::query()->create(['name' => 'م', 'email' => 'm@example.com', 'password' => 'secret-pass', 'status' => 'active', 'email_verified_at' => null]);
    $this->actingAs(User::factory()->role('admin')->create());

    Livewire::test(ListMembers::class)->callTableAction('resend_confirmation', $member);
    Notification::assertSentTo($member, VerifyEmail::class);

    Livewire::test(ListMembers::class)->callTableAction('confirm_email', $member)->assertHasNoTableActionErrors();
    expect($member->refresh()->isVerified())->toBeTrue();
});

it('titles member pages in the site language', function () {
    app(App\Core\Settings\Settings::class)->set('general.default_locale', 'en');

    $this->get('/members/login')->assertOk()->assertSee('<title>Sign in', false)->assertDontSee('<title>تسجيل الدخول', false);
    $this->get('/members/join')->assertOk()->assertSee('<title>Create account', false);
});

it('serves member pages in every language of a multilingual site', function () {
    app(App\Core\Settings\Settings::class)->set('general.default_locale', 'ar');
    app(App\Core\Settings\Settings::class)->set('languages.enabled', ['ar', 'en']);
    Notification::fake();

    $this->get('/members/login')->assertOk()->assertSee('<title>تسجيل الدخول', false)->assertSee(url('/en/members/login'), false);
    $this->get('/en/members/login')->assertOk()->assertSee('<title>Sign in', false)->assertSee('action="'.url('/en/members').'/login"', false);
    $this->get('/en/members')->assertRedirect(url('/en/members/login'));
    $this->get('/ar/members/join')->assertRedirect(url('/members/join'));

    $this->post('/en/members/join', ['name' => 'Sara', 'email' => 'sara@example.com', 'password' => 'secret-pass', 'password_confirmation' => 'secret-pass', 'plan' => $this->free->id])
        ->assertRedirect(url('/en/members/login'));
    $member = Member::query()->sole();
    expect($member->locale)->toBe('en')->and(VerifyEmail::url($member))->toStartWith(url('/en/members/verify/'));

    $this->get(VerifyEmail::url($member))->assertRedirect(url('/en/members/login'));
    $this->post('/en/members/login', ['email' => 'sara@example.com', 'password' => 'secret-pass'])->assertRedirect(url('/en/members/account'));
    $this->get('/en/members/account')->assertOk()->assertSee('action="'.url('/en/members').'/logout"', false);

    $this->post('/en/members/forgot', ['email' => 'sara@example.com']);
    Notification::assertSentTo($member, ResetPassword::class, fn (ResetPassword $mail) => str_starts_with($mail->toMail($member)->actionUrl, url('/en/members/reset/')));
});
