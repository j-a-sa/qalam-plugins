<?php

use App\Core\Settings\Settings;
use App\Models\Media;
use App\Models\Post;
use App\Models\User;
use App\Plugins\PluginManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use QalamAiAssistant\Filament\Resources\AltText\AltTextResource;
use QalamAiAssistant\Filament\Resources\Writing\Pages\ListWriting;
use QalamAiAssistant\Tools;
use Tests\TestCase;

pest()->extend(TestCase::class)->use(RefreshDatabase::class);

function qaiReply(string $text): array
{
    return ['content' => [['type' => 'text', 'text' => $text]]];
}

beforeEach(function () {
    expect(app(PluginManager::class)->activate('qalam-ai-assistant'))->toBe([]);
    \App\Core\Ai\Connection::save('test-key');
    app(Settings::class)->set('plugin.qalam-ai-assistant', ['model' => 'claude-sonnet-5-5', 'voice' => 'جمل قصيرة']);
});

it('drafts an article as a post', function () {
    Http::fake(['api.anthropic.com/*' => Http::response(qaiReply('```json
{"title":"دليل العناية بالفخار","excerpt":"نصائح سريعة.","html":"<h2>التنظيف</h2><p>استخدم ماء دافئاً.</p><script>x</script>","meta_title":"العناية بالفخار","meta_description":"كيف تنظف قطع الفخار وتحافظ عليها."}
```'))]);

    $post = Tools::draft('العناية بالفخار', "التنظيف\nالتخزين", 'ar', 'short', null);

    expect($post)->status->toBe(Post::DRAFT)->title->toBe('دليل العناية بالفخار')->meta_title->toBe('العناية بالفخار')
        ->and($post->content_html)->toContain('استخدم ماء دافئاً')->not->toContain('<script');

    Http::assertSent(fn ($r) => $r->hasHeader('x-api-key', 'test-key') && str_contains($r['system'], 'جمل قصيرة') && str_contains($r['messages'][0]['content'], 'التخزين'));
});

it('translates posts into linked drafts', function () {
    Http::fake(['api.anthropic.com/*' => Http::response(qaiReply('{"title":"Pottery care","excerpt":"Quick tips.","html":"<p>Use warm water.</p>"}'))]);
    $post = Post::factory()->published()->create(['title' => 'العناية بالفخار', 'slug' => 'care', 'locale' => 'ar']);

    $copy = Tools::translate($post, 'en', null);

    expect($copy)->locale->toBe('en')->status->toBe(Post::DRAFT)->title->toBe('Pottery care')
        ->and($copy->translation_group)->toBe($post->fresh()->translation_group)->not->toBeNull();
});

it('writes alt text from the image', function () {
    Storage::fake('uploads');
    $image = imagecreatetruecolor(8, 8);
    ob_start();
    imagepng($image);
    Storage::disk('uploads')->put('a.png', (string) ob_get_clean());
    $media = Media::query()->create(['path' => 'a.png', 'filename' => 'a.png', 'original_name' => 'cup.png', 'mime' => 'image/png', 'size' => 10]);
    Http::fake(['api.anthropic.com/*' => Http::response(qaiReply('"كوب فخاري أزرق على طاولة خشبية"'))]);

    expect(AltTextResource::generate($media->fresh(), 'ar'))->toBe('كوب فخاري أزرق على طاولة خشبية')
        ->and($media->fresh()->alt['ar'])->toBe('كوب فخاري أزرق على طاولة خشبية');

    Http::assertSent(fn ($r) => $r['messages'][0]['content'][0]['type'] === 'image' && $r['messages'][0]['content'][0]['source']['media_type'] === 'image/png');
});

it('saves reviewed SEO suggestions from the dashboard', function () {
    Http::fake(['api.anthropic.com/*' => Http::response(qaiReply('{"meta_title":"عنوان مقترح","meta_description":"وصف مقترح للمقال"}'))]);
    $post = Post::factory()->published()->create();
    $this->actingAs(User::factory()->role('admin')->create());

    Livewire::test(ListWriting::class)
        ->mountTableAction('seo', $post)
        ->assertTableActionDataSet(['meta_title' => 'عنوان مقترح'])
        ->setTableActionData(['meta_title' => 'عنوان معدّل', 'meta_description' => 'وصف مقترح للمقال'])
        ->callMountedTableAction()
        ->assertHasNoTableActionErrors();

    expect($post->fresh()->meta_title)->toBe('عنوان معدّل');
});

it('uses the site-wide Anthropic key from Settings > AI', function () {
    $fields = collect(json_decode(file_get_contents(dirname(__DIR__).'/settings.json'), true)['fields'])->keyBy('key');
    expect($fields)->not->toHaveKey('api_key');

    \App\Core\Ai\Connection::forget();
    expect(\QalamAiAssistant\Ai::configured())->toBeFalse();

    \App\Core\Ai\Connection::save('secret-key');
    expect(\QalamAiAssistant\Ai::key())->toBe('secret-key')->and(\QalamAiAssistant\Ai::configured())->toBeTrue()
        ->and(app(Settings::class)->get('ai.api_key'))->toStartWith('enc:')->not->toContain('secret-key');
});

it('stops each user at the daily request budget', function () {
    app(Settings::class)->set('plugin.qalam-ai-assistant', ['model' => 'claude-sonnet-5-5', 'voice' => '', 'daily_calls' => 2]);
    Http::fake(['api.anthropic.com/*' => Http::response(qaiReply('مرحباً'))]);
    $this->actingAs($first = User::factory()->role('admin')->create());

    expect(\QalamAiAssistant\Ai::ask('s', 'a'))->toBe('مرحباً')->and(\QalamAiAssistant\Ai::ask('s', 'b'))->toBe('مرحباً');
    expect(fn () => \QalamAiAssistant\Ai::ask('s', 'c'))->toThrow(\QalamAiAssistant\Agent\ToolError::class, __('qalam-ai-assistant::messages.daily_limit', ['count' => 2]));
    Http::assertSentCount(2);

    $this->actingAs(User::factory()->role('admin')->create());
    expect(\QalamAiAssistant\Ai::ask('s', 'd'))->toBe('مرحباً');

    $this->travel(1)->days();
    $this->actingAs($first);
    expect(\QalamAiAssistant\Ai::ask('s', 'e'))->toBe('مرحباً');
    Http::assertSentCount(4);
});
