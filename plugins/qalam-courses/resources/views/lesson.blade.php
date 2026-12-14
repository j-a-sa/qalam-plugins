<div class="qc">
    @include('qalam-courses::styles')
    <p style="margin:0"><a href="{{ $course->url() }}">{{ $course->title }}</a></p>
    <div class="qc-layout">
        <article>
            <h1 class="q-article__title">{{ $lesson->title }}</h1>
            @if ($finished)
                <div class="qc-note qc-ok" id="done" role="status">
                    <p style="margin:0 0 .6rem">🎓 {{ __('qalam-courses::messages.course_done') }}</p>
                    @if ($certificate)<a class="qc-btn" href="{{ $certificate }}">{{ __('qalam-courses::messages.view_certificate') }}</a>@endif
                </div>
            @endif
            @if ($lesson->embedUrl())
                <div class="qc-video"><iframe src="{{ $lesson->embedUrl() }}" title="{{ $lesson->title }}" loading="lazy" allow="encrypted-media; picture-in-picture; fullscreen" allowfullscreen referrerpolicy="strict-origin-when-cross-origin"></iframe></div>
            @elseif ($lesson->video_url)
                <p><a class="qc-btn qc-btn--quiet" href="{{ $lesson->video_url }}" target="_blank" rel="noopener noreferrer nofollow">▶ {{ __('qalam-courses::messages.watch') }}</a></p>
            @endif
            <div class="qc-body">{!! $lesson->bodyHtml() !!}</div>

            @if ($enrollment)
                <form method="post" action="{{ $complete }}" id="quiz">
                    @csrf
                    @if ($lesson->hasQuiz())
                        <div class="qc-quiz">
                            <h2 style="margin:0">{{ __('qalam-courses::messages.quiz') }}</h2>
                            <p style="margin:0">{{ __('qalam-courses::messages.quiz_pass', ['mark' => $lesson->pass_mark]) }}</p>
                            @if ($score !== null)<p class="qc-note qc-warn" role="alert" style="margin:0">{{ __('qalam-courses::messages.quiz_failed', ['score' => $score, 'mark' => $lesson->pass_mark]) }}</p>@endif
                            @foreach ($lesson->quiz as $i => $question)
                                <fieldset>
                                    <legend>{{ $loop->iteration }}. {{ $question['question'] }}</legend>
                                    @foreach ($question['options'] as $j => $option)
                                        <label><input type="radio" name="answers[{{ $i }}]" value="{{ $j }}" required> <span>{{ $option['text'] }}</span></label>
                                    @endforeach
                                </fieldset>
                            @endforeach
                        </div>
                    @endif
                    <div class="qc-nav">
                        @if ($previous)<a class="qc-btn qc-btn--quiet" href="{{ $previous }}">{{ __('qalam-courses::messages.previous') }}</a>@else<span></span>@endif
                        @if ($done && ! $lesson->hasQuiz())
                            @if ($following)<a class="qc-btn" href="{{ $following->url() }}">{{ __('qalam-courses::messages.next') }}</a>@endif
                        @else
                            <button type="submit" class="qc-btn">{{ $lesson->hasQuiz() ? __('qalam-courses::messages.submit_quiz') : ($following ? __('qalam-courses::messages.complete_next') : __('qalam-courses::messages.complete')) }}</button>
                        @endif
                    </div>
                </form>
            @else
                <p class="qc-note qc-warn">{{ __('qalam-courses::messages.preview_note') }} <a href="{{ $course->url() }}">{{ __('qalam-courses::messages.see_course') }}</a></p>
            @endif
        </article>
        <aside>
            @if ($enrollment)
                <p style="margin:0">{{ __('qalam-courses::messages.your_progress', ['percent' => $progress]) }}</p>
                <div class="qc-bar" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="{{ $progress }}"><span style="width:{{ $progress }}%"></span></div>
            @endif
            @include('qalam-courses::outline', ['lessons' => $lessons, 'enrolled' => (bool) $enrollment, 'currentId' => $lesson->id])
        </aside>
    </div>
</div>
