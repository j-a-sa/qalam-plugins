<?php

use App\Core\Settings\Settings;
use App\Models\ActivityLog;
use App\Models\Category;
use App\Models\Post;
use App\Models\User;
use App\Plugins\PluginManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use QalamAiAssistant\Agent\Agent;
use QalamAiAssistant\Filament\AgentPage;
use Tests\TestCase;

pest()->extend(TestCase::class)->use(RefreshDatabase::class);

function qaiAgentTool(string $id, string $name, array $input): array
{
    return ['id' => 'msg_'.$id, 'type' => 'message', 'role' => 'assistant', 'stop_reason' => 'tool_use', 'content' => [
        ['type' => 'thinking', 'thinking' => '', 'signature' => 'sig-'.$id],
        ['type' => 'tool_use', 'id' => $id, 'name' => $name, 'input' => $input],
    ]];
}

function qaiAgentText(string $text): array
{
    return ['id' => 'msg_text', 'type' => 'message', 'role' => 'assistant', 'stop_reason' => 'end_turn', 'content' => [['type' => 'text', 'text' => $text]]];
}

function qaiAgentFake(array ...$replies): void
{
    $sequence = Http::sequence();

    foreach ($replies as $reply) {
        $sequence->push($reply);
    }

    Http::fake(['api.anthropic.com/*' => $sequence]);
}

function qaiAgentRequests(): array
{
    return Http::recorded()->map(fn (array $pair) => $pair[0])->values()->all();
}

function qaiAgentLastResult(Request $request): array
{
    $messages = $request['messages'];

    return end($messages)['content'][0];
}

beforeEach(function () {
    expect(app(PluginManager::class)->activate('qalam-ai-assistant'))->toBe([]);
    \App\Core\Ai\Connection::save('test-key');
    app(Settings::class)->set('plugin.qalam-ai-assistant', ['model' => 'claude-sonnet-5-5', 'voice' => '']);
    $this->admin = User::factory()->role('admin')->create();
});

it('runs read tools on its own and keeps the loop going', function () {
    Post::factory()->published()->create(['title' => 'Pottery care guide']);
    qaiAgentFake(
        qaiAgentTool('t1', 'search_posts', ['query' => 'Pottery']),
        qaiAgentTool('t2', 'list_categories', []),
        qaiAgentText('Found one post about pottery.'),
    );
    $this->actingAs($this->admin);

    $page = Livewire::test(AgentPage::class)->set('prompt', 'Find pottery posts')->call('send')
        ->assertSee('Found one post about pottery.');

    $requests = qaiAgentRequests();
    $first = qaiAgentLastResult($requests[1]);

    expect($requests)->toHaveCount(3)
        ->and($requests[0]['tools'])->toHaveCount(14)
        ->and($requests[0]['messages'][0]['content'])->toBe('Find pottery posts')
        ->and($first)->tool_use_id->toBe('t1')->not->toHaveKey('is_error')
        ->and($first['content'])->toContain('Pottery care guide')
        ->and($requests[1]['messages'][1]['content'][0]['signature'])->toBe('sig-t1')
        ->and($requests[2]->body())->toContain('"input":{}')
        ->and($page->get('state')['pending'])->toBeNull();
});

it('holds write tools for the admin to approve', function () {
    qaiAgentFake(qaiAgentTool('w1', 'create_draft', ['type' => 'post', 'title' => 'Kiln basics', 'content' => 'Hello']));
    $this->actingAs($this->admin);

    $page = Livewire::test(AgentPage::class)->set('prompt', 'Write about kilns')->call('send')
        ->assertSee(__('qalam-ai-assistant::messages.agent_approval'))->assertSee('Kiln basics');

    expect(qaiAgentRequests())->toHaveCount(1)
        ->and($page->get('state')['pending'])->name->toBe('create_draft')
        ->and(Post::query()->where('title', 'Kiln basics')->exists())->toBeFalse();
});

it('creates only a draft when the admin approves', function () {
    $category = Category::query()->create(['name' => 'Ceramics', 'slug' => 'ceramics']);
    qaiAgentFake(
        qaiAgentTool('w1', 'create_draft', ['type' => 'post', 'title' => 'Kiln basics', 'content' => "## Firing\n\nUse **slow** heating.", 'excerpt' => 'Short intro.', 'category_ids' => [$category->id], 'status' => 'published']),
        qaiAgentText('The draft is ready.'),
    );
    $this->actingAs($this->admin);

    Livewire::test(AgentPage::class)->set('prompt', 'Write about kilns')->call('send')->call('approve')
        ->assertSee('The draft is ready.');

    $post = Post::query()->where('title', 'Kiln basics')->firstOrFail();
    $result = qaiAgentLastResult(qaiAgentRequests()[1]);

    expect($post)->status->toBe(Post::DRAFT)->author_id->toBe($this->admin->id)->excerpt->toBe('Short intro.')
        ->and($post->content_html)->toContain('Firing')->toContain('<strong>slow</strong>')
        ->and($post->categories()->pluck('categories.id')->all())->toBe([$category->id])
        ->and($result)->not->toHaveKey('is_error')
        ->and($result['content'])->toContain('"status":"draft"')
        ->and(ActivityLog::query()->where('action', 'ai_agent.create_draft')->where('subject', 'post:'.$post->id)->exists())->toBeTrue();
});

it('sends a rejection back to the model', function () {
    $post = Post::factory()->published()->create(['excerpt' => 'Old excerpt']);
    qaiAgentFake(
        qaiAgentTool('w1', 'update_post_excerpt', ['id' => $post->id, 'excerpt' => 'New excerpt']),
        qaiAgentText('Understood.'),
    );
    $this->actingAs($this->admin);

    $page = Livewire::test(AgentPage::class)->set('prompt', 'Fix the excerpt')->call('send')
        ->assertSee('Old excerpt')->assertSee('New excerpt')
        ->call('reject');

    expect(qaiAgentLastResult(qaiAgentRequests()[1]))->toBe(['type' => 'tool_result', 'tool_use_id' => 'w1', 'content' => 'Rejected by the admin', 'is_error' => true])
        ->and($post->fresh()->excerpt)->toBe('Old excerpt')
        ->and($page->get('state')['pending'])->toBeNull();
});

it('does not let a user change posts they may not edit', function () {
    $author = User::factory()->role('author')->create();
    $other = Post::factory()->published()->create(['meta_title' => 'Theirs']);
    $own = Post::factory()->create(['author_id' => $author->id, 'excerpt' => 'Mine']);
    qaiAgentFake(
        qaiAgentTool('w1', 'update_post_seo', ['id' => $other->id, 'seo_title' => 'Hijacked']),
        qaiAgentTool('w2', 'update_post_excerpt', ['id' => $own->id, 'excerpt' => 'Changed']),
        qaiAgentText('Done.'),
    );
    $this->actingAs($author);

    $page = Livewire::test(AgentPage::class)->set('prompt', 'Edit things')->call('send');

    expect(qaiAgentLastResult(qaiAgentRequests()[1]))->is_error->toBeTrue()
        ->and($page->get('state')['pending'])->name->toBe('update_post_excerpt');

    $own->update(['author_id' => $this->admin->id]);
    $page->call('approve');

    expect(qaiAgentLastResult(qaiAgentRequests()[2]))->is_error->toBeTrue()->content->toContain('may not edit')
        ->and($other->fresh()->meta_title)->toBe('Theirs')
        ->and($own->fresh()->excerpt)->toBe('Mine')
        ->and(ActivityLog::query()->where('action', 'like', 'ai_agent.%')->count())->toBe(0);
});

it('stops after eight model calls per request', function () {
    Http::fake(['api.anthropic.com/*' => Http::sequence()->whenEmpty(Http::response(qaiAgentTool('r', 'site_info', [])))]);
    $this->actingAs($this->admin);

    $page = Livewire::test(AgentPage::class)->set('prompt', 'Loop forever')->call('send')
        ->assertSee(__('qalam-ai-assistant::messages.agent_limit', ['count' => Agent::MAX_ITERATIONS]));

    expect(qaiAgentRequests())->toHaveCount(Agent::MAX_ITERATIONS)
        ->and(end($page->get('state')['messages'])['role'])->toBe('user');

    $page->set('prompt', 'Go on')->call('send');

    $messages = qaiAgentRequests()[Agent::MAX_ITERATIONS]['messages'];
    expect(end($messages)['content'])->toHaveCount(2)
        ->and(end($messages)['content'][1])->toBe(['type' => 'text', 'text' => 'Go on']);
});

it('keeps the conversation to thirty requests and trims old tool results', function () {
    $post = Post::factory()->published()->create(['title' => 'A post', 'excerpt' => str_repeat('long text ', 40)]);
    Http::fake(['api.anthropic.com/*' => Http::sequence()
        ->push(qaiAgentTool('r1', 'get_post', ['id' => $post->id]))
        ->whenEmpty(Http::response(qaiAgentText('ok')))]);
    $agent = new Agent(Agent::fresh(), $this->admin);

    foreach (range(1, 3) as $i) {
        $agent->send('Message '.$i);
    }

    expect(json_encode($agent->state['messages']))->toContain('long text')->toContain('sig-r1');

    $agent->send('Message 4');

    expect(json_encode($agent->state['messages']))->not->toContain('long text')->not->toContain('sig-r1')
        ->and($agent->state['messages'][2]['content'][0])->tool_use_id->toBe('r1');

    foreach (range(5, Agent::MAX_TURNS + 3) as $i) {
        $agent->send('Message '.$i);
    }

    $messages = $agent->state['messages'];

    expect(collect($messages)->where('role', 'user')->count())->toBe(Agent::MAX_TURNS)
        ->and($messages[0]['content'])->toBe('Message 4');
});

it('is closed on the demo and to users who cannot edit content', function () {
    $this->actingAs($this->admin);
    expect(AgentPage::canAccess())->toBeTrue();
    $this->get(AgentPage::getUrl())->assertOk()->assertSee(__('qalam-ai-assistant::messages.agent_send'));

    config(['qalam.demo.enabled' => true]);
    expect(AgentPage::canAccess())->toBeFalse();

    config(['qalam.demo.enabled' => false]);
    $this->actingAs(User::factory()->create());
    expect(AgentPage::canAccess())->toBeFalse();
});

it('keeps only safe links and no attributes in model HTML', function () {
    $html = \QalamAiAssistant\Ai::html('<p class="x" onclick="go()">Hi <a href="javascript:alert(1)">bad</a> <a href=\'https://example.com/a?b=1&amp;c=2\' onmouseover="x()">ok</a> <a href="/about">rel</a></p>');

    expect($html)->toBe('<p>Hi <a>bad</a> <a href="https://example.com/a?b=1&amp;c=2">ok</a> <a href="/about">rel</a></p>');
});
