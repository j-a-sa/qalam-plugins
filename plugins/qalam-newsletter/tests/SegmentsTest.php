<?php

use App\Core\Settings\Settings;
use App\Models\Post;
use App\Models\User;
use App\Plugins\PluginManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Livewire\Livewire;
use QalamNewsletter\Filament\Resources\Campaigns\Pages\CreateCampaign;
use QalamNewsletter\Filament\Resources\Segments\Pages\CreateSegment;
use QalamNewsletter\Filament\Resources\Subscribers\Pages\ListSubscribers;
use QalamNewsletter\Models\Campaign;
use QalamNewsletter\Models\Segment;
use QalamNewsletter\Models\Subscriber;
use QalamNewsletter\Models\Tag;
use QalamNewsletter\Sender;
use QalamNewsletter\Signup;
use Tests\TestCase;

pest()->extend(TestCase::class)->use(RefreshDatabase::class);

function qnsToken(): string
{
    return Crypt::encryptString((string) (now()->timestamp - 30));
}

function qnsSubscriber(string $email, string $status = Subscriber::ACTIVE, array $tags = [], array $extra = []): Subscriber
{
    $subscriber = Subscriber::query()->create(['email' => $email, 'status' => $status] + $extra);
    $subscriber->tags()->sync(array_map(fn (Tag $t) => $t->id, $tags));

    return $subscriber;
}

function qnsSent(): array
{
    return app('mail.manager')->mailer('array')->getSymfonyTransport()->messages()
        ->map(fn ($m) => $m->getOriginalMessage()->getTo()[0]->getAddress())->sort()->values()->all();
}

beforeEach(function () {
    config(['mail.default' => 'array', 'mail.from.address' => 'news@example.com']);
    expect(app(PluginManager::class)->activate('qalam-newsletter'))->toBe([]);
    $this->vip = Tag::query()->create(['name' => 'VIP']);
    $this->offers = Tag::query()->create(['name' => 'عروض']);
});

it('makes unique slugs and tags subscribers through the API, ignoring unknown tags', function () {
    $again = Tag::query()->create(['name' => 'vip']);
    expect($this->vip->slug)->toBe('vip')->and($again->slug)->toBe('vip-2')->and($this->offers->slug)->toBe('عروض');

    $subscriber = qnsSubscriber('sara@example.com');
    expect($subscriber->tagWith(['VIP', 'عروض', 'nope']))->toHaveCount(2)
        ->and($subscriber->tags()->pluck('name')->sort()->values()->all())->toBe(['VIP', 'عروض']);

    $subscriber->tagWith(['vip']);
    expect($subscriber->tags()->count())->toBe(2);
});

it('lets staff add, remove and filter subscribers by tag', function () {
    $this->actingAs(User::factory()->role('admin')->create());
    $a = qnsSubscriber('a@example.com');
    $b = qnsSubscriber('b@example.com');
    $c = qnsSubscriber('c@example.com');

    Livewire::test(ListSubscribers::class)
        ->callTableBulkAction('add_tags', [$a, $b], ['tags' => [$this->vip->id, $this->offers->id]])
        ->assertHasNoTableBulkActionErrors();
    expect($a->tags()->count())->toBe(2)->and($b->tags()->count())->toBe(2)->and($c->tags()->count())->toBe(0);

    Livewire::test(ListSubscribers::class)->callTableBulkAction('remove_tags', [$b], ['tags' => [$this->offers->id]]);
    expect($b->tags()->pluck('name')->all())->toBe(['VIP']);

    Livewire::test(ListSubscribers::class)
        ->filterTable('tags', [$this->offers->id])
        ->assertCanSeeTableRecords([$a])
        ->assertCanNotSeeTableRecords([$b, $c]);
});

it('gives signup form tags only when they are signed and exist', function () {
    $post = Post::factory()->published()->create([
        'content' => ['type' => 'doc', 'content' => [['type' => 'customBlock', 'attrs' => ['id' => 'qalam-newsletter', 'config' => ['title' => 'نشرة العروض', 'tags' => ['عروض', 'deleted']]]]]],
    ]);
    $html = $this->get('/blog/'.$post->slug)->assertOk()->assertSee('نشرة العروض')->getContent();

    expect($html)->toContain('name="tags" value="عروض"')->toContain('name="tags_sig" value="'.Signup::sign('عروض').'"')->not->toContain('deleted');

    $this->postJson('/qalam-newsletter/subscribe', ['email' => 'a@example.com', 'tags' => 'عروض', 'tags_sig' => Signup::sign('عروض'), '_t' => qnsToken()])->assertOk();
    expect(Subscriber::query()->where('email', 'a@example.com')->sole()->tags()->pluck('name')->all())->toBe(['عروض']);

    $this->postJson('/qalam-newsletter/subscribe', ['email' => 'b@example.com', 'tags' => 'vip', '_t' => qnsToken()])->assertOk();
    $this->postJson('/qalam-newsletter/subscribe', ['email' => 'c@example.com', 'tags' => 'vip,عروض', 'tags_sig' => Signup::sign('عروض'), '_t' => qnsToken()])->assertOk();
    $this->postJson('/qalam-newsletter/subscribe', ['email' => 'd@example.com', 'tags' => 'ghost,vip', 'tags_sig' => Signup::sign('ghost,vip'), '_t' => qnsToken()])->assertOk();

    expect(Subscriber::query()->where('email', 'b@example.com')->sole()->tags()->count())->toBe(0)
        ->and(Subscriber::query()->where('email', 'c@example.com')->sole()->tags()->count())->toBe(0)
        ->and(Subscriber::query()->where('email', 'd@example.com')->sole()->tags()->pluck('name')->all())->toBe(['VIP'])
        ->and(Tag::query()->count())->toBe(2);

    $gone = qnsSubscriber('gone@example.com', Subscriber::UNSUBSCRIBED);
    $this->postJson('/qalam-newsletter/subscribe', ['email' => 'gone@example.com', 'tags' => 'vip', 'tags_sig' => Signup::sign('vip'), '_t' => qnsToken()])->assertOk();
    expect($gone->tags()->count())->toBe(0)->and($gone->fresh()->status)->toBe(Subscriber::UNSUBSCRIBED);
});

it('adds no tags from the signup form to a subscriber who is already active', function () {
    $active = qnsSubscriber('active@example.com', Subscriber::ACTIVE);
    $this->postJson('/qalam-newsletter/subscribe', ['email' => 'active@example.com', 'tags' => 'vip', 'tags_sig' => Signup::sign('vip'), '_t' => qnsToken()])->assertOk();

    expect($active->tags()->count())->toBe(0)->and($active->fresh()->status)->toBe(Subscriber::ACTIVE);
});

it('tags footer signups from the settings', function () {
    $settings = app(Settings::class);
    $settings->set('plugin.qalam-newsletter', array_merge((array) $settings->get('plugin.qalam-newsletter', []), ['footer_tags' => 'vip, missing']));

    $this->get('/')->assertOk()->assertSee('name="tags" value="vip"', false)->assertSee(Signup::sign('vip'), false);
});

it('matches segment rules with all and any', function () {
    $old = qnsSubscriber('old@example.com', Subscriber::ACTIVE, [$this->vip], ['locale' => 'ar', 'source' => 'footer']);
    $old->forceFill(['created_at' => now()->subDays(40)])->save();
    $vipNew = qnsSubscriber('vipnew@example.com', Subscriber::ACTIVE, [$this->vip, $this->offers], ['locale' => 'en', 'source' => 'popup']);
    $plain = qnsSubscriber('plain@example.com', Subscriber::PENDING, [], ['locale' => 'ar', 'source' => 'popup']);
    $offer = qnsSubscriber('offer@example.com', Subscriber::UNSUBSCRIBED, [$this->offers], ['locale' => 'en']);

    $emails = fn (string $match, array $rules) => Segment::matching($match, $rules)->orderBy('email')->pluck('email')->all();
    $cutoff = now()->subDays(10)->toDateString();

    expect($emails('all', [['type' => 'has_tag', 'tag' => $this->vip->id]]))->toBe(['old@example.com', 'vipnew@example.com'])
        ->and($emails('all', [['type' => 'has_tag', 'tag' => $this->vip->id], ['type' => 'not_tag', 'tag' => $this->offers->id]]))->toBe(['old@example.com'])
        ->and($emails('any', [['type' => 'has_tag', 'tag' => $this->vip->id], ['type' => 'has_tag', 'tag' => $this->offers->id]]))->toBe(['offer@example.com', 'old@example.com', 'vipnew@example.com'])
        ->and($emails('all', [['type' => 'before', 'date' => $cutoff]]))->toBe(['old@example.com'])
        ->and($emails('all', [['type' => 'after', 'date' => $cutoff], ['type' => 'locale', 'locale' => 'ar']]))->toBe(['plain@example.com'])
        ->and($emails('any', [['type' => 'source', 'source' => 'footer'], ['type' => 'status', 'status' => Subscriber::UNSUBSCRIBED]]))->toBe(['offer@example.com', 'old@example.com'])
        ->and($emails('all', [['type' => 'status', 'status' => Subscriber::ACTIVE], ['type' => 'source', 'source' => 'popup']]))->toBe(['vipnew@example.com'])
        ->and($emails('any', [['type' => 'not_tag', 'tag' => $this->vip->id], ['type' => 'locale', 'locale' => 'en']]))->toBe(['offer@example.com', 'plain@example.com', 'vipnew@example.com'])
        ->and($emails('all', [['type' => 'bogus'], ['type' => 'has_tag']]))->toHaveCount(4);

    $segment = Segment::query()->create(['name' => 'VIP', 'match' => 'all', 'rules' => [['type' => 'has_tag', 'tag' => $this->vip->id]]]);
    expect($segment->fresh()->subscribers()->count())->toBe(2);
});

it('shows a live count in the segment editor and saves the rules', function () {
    $this->actingAs(User::factory()->role('admin')->create());
    qnsSubscriber('a@example.com', Subscriber::ACTIVE, [$this->vip]);
    qnsSubscriber('b@example.com', Subscriber::PENDING, [$this->vip]);
    qnsSubscriber('c@example.com');

    $page = Livewire::test(CreateSegment::class)
        ->fillForm(['name' => 'كبار العملاء', 'match' => 'all', 'rules' => [['type' => 'has_tag', 'tag' => $this->vip->id]]]);

    $page->assertSee(__('qalam-newsletter::messages.matching_count', ['count' => 2, 'active' => 1]));
    $page->call('create')->assertHasNoFormErrors();

    $segment = Segment::query()->sole();
    expect($segment->name)->toBe('كبار العملاء')->and($segment->subscribers()->count())->toBe(2);
});

it('resolves campaign audiences at send time without unconfirmed or unsubscribed people', function () {
    qnsSubscriber('both@example.com', Subscriber::ACTIVE, [$this->vip, $this->offers]);
    qnsSubscriber('vip@example.com', Subscriber::ACTIVE, [$this->vip]);
    qnsSubscriber('pending@example.com', Subscriber::PENDING, [$this->vip]);
    qnsSubscriber('gone@example.com', Subscriber::UNSUBSCRIBED, [$this->offers]);
    qnsSubscriber('none@example.com');

    $byTags = Campaign::query()->create(['subject' => 'وسوم', 'body' => '<p>x</p>', 'audience_type' => Campaign::TO_TAGS, 'tag_ids' => [$this->vip->id, $this->offers->id]]);
    $segment = Segment::query()->create(['name' => 'بدون VIP', 'match' => 'all', 'rules' => [['type' => 'not_tag', 'tag' => $this->vip->id]]]);
    $bySegment = Campaign::query()->create(['subject' => 'شريحة', 'body' => '<p>x</p>', 'audience_type' => Campaign::TO_SEGMENT, 'segment_id' => $segment->id]);
    $everyone = Campaign::query()->create(['subject' => 'الكل', 'body' => '<p>x</p>']);
    $noTags = Campaign::query()->create(['subject' => 'فارغة', 'body' => '<p>x</p>', 'audience_type' => Campaign::TO_TAGS, 'tag_ids' => []]);

    expect($byTags->audience()->orderBy('email')->pluck('email')->all())->toBe(['both@example.com', 'vip@example.com'])
        ->and($bySegment->audience()->pluck('email')->all())->toBe(['none@example.com'])
        ->and($everyone->audience()->count())->toBe(3)
        ->and($noTags->audience()->count())->toBe(0);

    qnsSettings(['per_minute' => 50]);
    $plugin = app(PluginManager::class)->instance('qalam-newsletter');
    (new Sender($plugin))->start($byTags);
    expect($byTags->fresh()->recipients)->toBe(2);

    Subscriber::query()->where('email', 'vip@example.com')->sole()->unsubscribe();
    Subscriber::query()->where('email', 'pending@example.com')->sole()->tags()->detach();
    (new Sender($plugin))->tick();

    expect(qnsSent())->toBe(['both@example.com'])->and($byTags->fresh()->status)->toBe(Campaign::SENT);

    $segment->delete();
    expect($bySegment->fresh()->audience()->count())->toBe(0);
});

it('shows the recipient count in the campaign form and saves the audience', function () {
    $this->actingAs(User::factory()->role('admin')->create());
    qnsSubscriber('a@example.com', Subscriber::ACTIVE, [$this->vip]);
    qnsSubscriber('b@example.com', Subscriber::ACTIVE, [$this->vip, $this->offers]);
    qnsSubscriber('c@example.com', Subscriber::PENDING, [$this->vip]);
    qnsSubscriber('d@example.com');

    $page = Livewire::test(CreateCampaign::class)
        ->fillForm(['subject' => 'عرض خاص', 'body' => '<p>مرحباً</p>', 'audience_type' => Campaign::TO_TAGS, 'tag_ids' => [$this->vip->id, $this->offers->id]]);

    $page->assertSee(__('qalam-newsletter::messages.recipients_count', ['count' => 2]));
    $page->call('create')->assertHasNoFormErrors();

    $campaign = Campaign::query()->sole();
    expect($campaign->audience_type)->toBe(Campaign::TO_TAGS)->and($campaign->tagIds())->toEqualCanonicalizing([$this->vip->id, $this->offers->id])
        ->and($campaign->audience()->count())->toBe(2);

    Livewire::test(CreateCampaign::class)->fillForm(['subject' => 'x', 'body' => '<p>x</p>', 'audience_type' => Campaign::TO_SEGMENT])
        ->call('create')->assertHasFormErrors(['segment_id' => 'required']);
});

it('imports and exports tags in the CSV', function () {
    $this->actingAs(User::factory()->role('admin')->create());
    qnsSubscriber('old@example.com');

    Livewire::test(ListSubscribers::class)->callAction('import', [
        'emails' => "new@example.com, سارة, VIP|جديد\nold@example.com, , عروض\nbad-line",
        'tags' => [$this->offers->id],
    ])->assertHasNoActionErrors();

    $new = Subscriber::query()->where('email', 'new@example.com')->sole();
    expect($new->tags()->pluck('name')->sort()->values()->all())->toBe(['VIP', 'جديد', 'عروض'])
        ->and(Subscriber::query()->where('email', 'old@example.com')->sole()->tags()->pluck('name')->all())->toBe(['عروض'])
        ->and(Tag::query()->count())->toBe(3);

    $response = Livewire::test(ListSubscribers::class)->callAction('export');
    $download = $response->effects['download'] ?? null;
    expect($download)->not->toBeNull();
    $csv = base64_decode($download['content']);
    expect($csv)->toContain('email,name,tags,status')->toContain('new@example.com,سارة,VIP|جديد|عروض,active');
});

function qnsSettings(array $values): void
{
    $settings = app(Settings::class);
    $settings->set('plugin.qalam-newsletter', array_merge((array) $settings->get('plugin.qalam-newsletter', []), $values));
}
