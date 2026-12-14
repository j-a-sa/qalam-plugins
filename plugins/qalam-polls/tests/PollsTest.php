<?php

use App\Core\Security\AntiBot;
use App\Models\Post;
use App\Models\User;
use App\Plugins\PluginManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use QalamPolls\Models\Poll;
use QalamPolls\Models\Response;
use Tests\TestCase;

pest()->extend(TestCase::class)->use(RefreshDatabase::class);

beforeEach(function () {
    expect(app(PluginManager::class)->activate('qalam-polls'))->toBe([]);
});

function makePoll(array $attributes = []): Poll
{
    return Poll::query()->create($attributes + [
        'title' => 'أي لون تفضّل؟',
        'kind' => 'poll',
        'questions' => [['label' => 'اللون', 'type' => 'single', 'required' => true, 'options' => [['label' => 'أزرق'], ['label' => 'أخضر']]]],
    ]);
}

function pollVote(Poll $poll, array $answers, string $ip = '10.0.0.1', array $cookies = [], array $extra = [])
{
    $token = AntiBot::token();
    test()->travel(5)->seconds();

    return test()->withServerVariables(['REMOTE_ADDR' => $ip])->withCredentials()->withCookies($cookies)
        ->postJson('/qalam-polls/'.$poll->slug, ['a' => $answers, '_t' => $token, '_locale' => 'ar'] + $extra);
}

function optionId(Poll $poll, int $question, int $option): string
{
    return $poll->questions[$question]['options'][$option]['id'];
}

it('gives questions and choices stable ids that survive an edit', function () {
    $poll = makePoll();
    $id = $poll->questions[0]['id'];
    $blue = optionId($poll, 0, 0);

    $questions = $poll->questions;
    $questions[0]['options'] = array_reverse($questions[0]['options']);
    $questions[0]['options'][] = ['label' => 'أحمر'];
    $poll->update(['questions' => $questions]);

    expect($poll->fresh()->questions[0]['id'])->toBe($id)
        ->and($poll->fresh()->questions[0]['options'][1]['id'])->toBe($blue)
        ->and($poll->fresh()->questions[0]['options'][2]['id'])->toMatch('/^o[a-z0-9]{7}$/');
});

it('shows the poll in a post, counts a vote and returns the results', function () {
    $poll = makePoll();
    $post = Post::factory()->published()->create(['content' => ['type' => 'doc', 'content' => [['type' => 'customBlock', 'attrs' => ['id' => 'qalam-polls', 'config' => ['poll' => $poll->slug]]]]]]);

    $this->get('/blog/'.$post->slug)->assertOk()->assertSee('أي لون تفضّل؟')->assertSee('أخضر')->assertSee('name="a['.$poll->questions[0]['id'].']"', false);

    $reply = pollVote($poll, [$poll->questions[0]['id'] => optionId($poll, 0, 1)])
        ->assertOk()->assertJsonPath('ok', true)->assertJsonPath('message', 'شكرًا لتصويتك.')
        ->assertJsonPath('results.people', 1)->assertJsonPath('results.questions.0.options.1.votes', 1)->assertJsonPath('results.questions.0.options.1.percent', 100)
        ->assertCookie('qalam_poll_'.$poll->id);

    expect($poll->fresh()->responses_count)->toBe(1)->and(Response::query()->count())->toBe(1);

    pollVote($poll, [$poll->questions[0]['id'] => optionId($poll, 0, 0)], '10.0.0.1', ['qalam_poll_'.$poll->id => '1'])
        ->assertStatus(409)->assertJsonPath('message', 'سبق أن أجبت.');

    expect(Response::query()->count())->toBe(1);
});

it('allows one answer per internet address when asked', function () {
    $poll = makePoll(['limit' => 'network']);
    $q = $poll->questions[0]['id'];

    pollVote($poll, [$q => optionId($poll, 0, 0)], '10.0.0.5')->assertOk();
    pollVote($poll, [$q => optionId($poll, 0, 0)], '10.0.0.5')->assertStatus(409);
    pollVote($poll, [$q => optionId($poll, 0, 1)], '10.0.0.6')->assertOk()->assertJsonPath('results.people', 2);
});

it('marks a quiz and keeps written answers out of the public results', function () {
    $poll = Poll::query()->create([
        'title' => 'اختبار قصير', 'kind' => 'quiz', 'results' => 'after',
        'questions' => [
            ['label' => 'عاصمة السعودية', 'type' => 'single', 'options' => [['label' => 'الرياض', 'correct' => true], ['label' => 'جدة']]],
            ['label' => 'الألوان الأساسية', 'type' => 'multiple', 'options' => [['label' => 'أحمر', 'correct' => true], ['label' => 'أزرق', 'correct' => true], ['label' => 'بني']]],
            ['label' => 'رأيك', 'type' => 'text', 'required' => false],
        ],
    ]);
    $q = array_column($poll->questions, 'id');

    $reply = pollVote($poll, [$q[0] => optionId($poll, 0, 0), $q[1] => [optionId($poll, 1, 0)], $q[2] => 'سؤال لطيف'])
        ->assertOk()->assertJsonPath('quiz.score', 1)->assertJsonPath('quiz.total', 2)
        ->assertJsonPath('quiz.questions.'.$q[0].'.right', true)->assertJsonPath('quiz.questions.'.$q[1].'.right', false);

    expect($reply->json('quiz.questions.'.$q[1].'.correct'))->toEqualCanonicalizing([optionId($poll, 1, 0), optionId($poll, 1, 1)])
        ->and(collect($reply->json('results.questions'))->pluck('type')->all())->not->toContain('text')
        ->and($reply->getContent())->not->toContain('سؤال لطيف')
        ->and(Response::query()->first()->score)->toBe(1);
});

it('shows a quiz score in green only when every answer is right', function () {
    $poll = Poll::query()->create(['title' => 'اختبار', 'kind' => 'quiz', 'questions' => [['label' => 'عاصمة السعودية', 'type' => 'single', 'options' => [['label' => 'الرياض', 'correct' => true], ['label' => 'جدة']]]]]);
    $post = Post::factory()->published()->create(['content' => ['type' => 'doc', 'content' => [['type' => 'customBlock', 'attrs' => ['id' => 'qalam-polls', 'config' => ['poll' => $poll->slug]]]]]]);

    $this->get('/blog/'.$post->slug)->assertOk()
        ->assertSee('.qalam-poll .qp-warn{background:#fffbeb;color:#92400e}', false)
        ->assertSee("j.quiz.score === j.quiz.total ? true : 'warn'", false)
        ->assertSee("ok === 'warn' ? 'qp-warn' : ok ? 'qp-ok' : 'qp-err'", false);
});

it('checks answers', function () {
    $poll = Poll::query()->create(['title' => 'استبيان', 'kind' => 'survey', 'questions' => [
        ['label' => 'الخدمة', 'type' => 'rating'],
        ['label' => 'الفرع', 'type' => 'single', 'options' => [['label' => 'أ'], ['label' => 'ب']]],
    ]]);
    $q = array_column($poll->questions, 'id');

    pollVote($poll, [$q[0] => 4])->assertStatus(422)->assertJsonPath('message', 'أجب عن «الفرع» من فضلك.');
    pollVote($poll, [$q[0] => 9, $q[1] => optionId($poll, 1, 0)])->assertStatus(422)->assertJsonPath('message', 'الإجابة عن «الخدمة» ليست من الخيارات.');
    pollVote($poll, [$q[0] => 4, $q[1] => 'other'])->assertStatus(422);
    pollVote($poll, [$q[0] => 4, $q[1] => optionId($poll, 1, 1)])->assertOk()->assertJsonPath('message', 'شكرًا، وصلتنا إجاباتك.')->assertJsonMissingPath('results');

    expect($poll->tally()['questions'][0]['average'])->toBe(4.0);
});

it('shows results only as the poll allows', function () {
    $never = makePoll(['title' => 'سري', 'results' => 'never']);
    $always = makePoll(['title' => 'علني', 'results' => 'always']);
    $closed = makePoll(['title' => 'عند الإغلاق', 'results' => 'closed']);

    $this->getJson('/qalam-polls/'.$never->slug.'/results')->assertForbidden();
    $this->getJson('/qalam-polls/'.$always->slug.'/results')->assertOk()->assertJsonPath('results.people', 0);
    $this->getJson('/qalam-polls/'.$closed->slug.'/results')->assertForbidden();

    $closed->update(['closes_at' => now()->subMinute()]);
    $this->getJson('/qalam-polls/'.$closed->slug.'/results')->assertOk();
    pollVote($closed, [$closed->questions[0]['id'] => optionId($closed, 0, 0)])->assertStatus(410)->assertJsonPath('message', 'أُغلق هذا الاستطلاع.');
});

it('quietly ignores bots and limits fast repeats', function () {
    $poll = makePoll(['limit' => 'none']);
    $q = $poll->questions[0]['id'];

    $this->postJson('/qalam-polls/'.$poll->slug, ['a' => [$q => optionId($poll, 0, 0)]])->assertOk();
    pollVote($poll, [$q => optionId($poll, 0, 0)], '10.0.0.9', [], ['_website' => 'http://spam.example'])->assertOk();
    expect(Response::query()->count())->toBe(0);

    foreach (range(1, 10) as $i) {
        pollVote($poll, [$q => optionId($poll, 0, 0)], '10.0.0.7')->assertOk();
    }

    pollVote($poll, [$q => optionId($poll, 0, 0)], '10.0.0.7')->assertStatus(429);
    expect(Response::query()->count())->toBe(10);
});

it('gives editors the list, editor, results and a safe CSV export', function () {
    $poll = Poll::query()->create(['title' => 'رأي العملاء', 'kind' => 'survey', 'questions' => [
        ['label' => 'اقتراحك', 'type' => 'text'],
        ['label' => 'الفرع', 'type' => 'multiple', 'options' => [['label' => 'الرياض'], ['label' => 'جدة']]],
    ]]);
    $q = array_column($poll->questions, 'id');
    pollVote($poll, [$q[0] => '=HYPERLINK("http://x")', $q[1] => [optionId($poll, 1, 0), optionId($poll, 1, 1)]])->assertOk();

    $editor = User::factory()->role('editor')->create();
    $this->actingAs($editor)->get('/admin/qalam-polls')->assertOk()->assertSee('رأي العملاء');
    $this->actingAs($editor)->get('/admin/qalam-polls/'.$poll->id.'/edit')->assertOk();
    $this->actingAs($editor)->get('/admin/qalam-polls/'.$poll->id.'/results')->assertOk()->assertSee('=HYPERLINK')->assertSee('الرياض');

    ob_start();
    \QalamPolls\Exporter::download($poll->fresh())->sendContent();
    $csv = (string) ob_get_clean();
    expect($csv)->toContain("'=HYPERLINK")->toContain('الرياض | جدة')->toContain('اقتراحك');
    expect(\QalamPolls\Exporter::cell('=1+1'))->toBe("'=1+1")
        ->and(\QalamPolls\Exporter::cell('-5'))->toBe("'-5");

    $this->actingAs(User::factory()->role('author')->create());
    expect(\QalamPolls\Filament\Resources\Polls\PollResource::canViewAny())->toBeFalse();
});
