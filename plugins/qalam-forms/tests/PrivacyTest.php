<?php

use App\Core\Privacy\PersonalData;
use App\Plugins\PluginManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use QalamForms\Models\Form;
use QalamForms\Models\Submission;
use Tests\TestCase;

pest()->extend(TestCase::class)->use(RefreshDatabase::class);

it('finds and deletes the form submissions that contain an email address', function () {
    expect(app(PluginManager::class)->activate('qalam-forms'))->toBe([]);
    $form = Form::query()->where('slug', 'contact')->firstOrFail();
    $data = fn (string $email) => ['name' => ['label' => 'الاسم', 'value' => 'سارة'], 'email' => ['label' => 'البريد', 'value' => $email]];

    Submission::query()->create(['form_id' => $form->id, 'data' => $data('Sara_Q@example.com')]);
    $similar = Submission::query()->create(['form_id' => $form->id, 'data' => $data('saraXq@example.com')]);
    $longer = Submission::query()->create(['form_id' => $form->id, 'data' => $data('my.sara_q@example.com')]);

    expect(PersonalData::export('sara_q@example.com')['groups']['qalam-forms']['items'])->toHaveCount(1)
        ->and(PersonalData::erase('sara_q@example.com')['qalam-forms']['erased'])->toBe(1)
        ->and(Submission::query()->pluck('id')->sort()->values()->all())->toBe([$similar->id, $longer->id]);
});
