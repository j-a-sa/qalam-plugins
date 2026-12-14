<div class="qc">
    @include('qalam-courses::styles')
    @if ($schema)<script type="application/ld+json">{!! $schema !!}</script>@endif
    <h1 class="q-article__title">{{ $course->title }}</h1>
    <div class="qc-meta">
        <span class="qc-tag">{{ trans_choice('qalam-courses::messages.lessons_count', count($lessons), ['count' => count($lessons)]) }}</span>
        @if ($course->level)<span class="qc-tag">{{ __('qalam-courses::messages.level_'.$course->level) }}</span>@endif
        @if ($course->certificate)<span class="qc-tag">{{ __('qalam-courses::messages.with_certificate') }}</span>@endif
    </div>
    @if ($notice)<p class="qc-note qc-warn" role="status">{{ $notice }}</p>@endif
    @if ($course->imageUrl())<img src="{{ $course->imageUrl() }}" alt="" style="width:100%;max-height:380px;object-fit:cover;border-radius:.9rem;margin:1rem 0">@endif
    @if ($course->summary)<p><strong>{{ $course->summary }}</strong></p>@endif
    <div class="qc-body">{!! $course->descriptionHtml() !!}</div>

    <div class="qc-note {{ $enrollment ? 'qc-ok' : '' }}" style="border:1px solid var(--q-border,rgba(0,0,0,.12))">
        @if ($enrollment)
            @if ($enrollment->completed_at)
                <p style="margin:0 0 .6rem">🎓 {{ __('qalam-courses::messages.finished_on', ['date' => qalam_date($enrollment->completed_at)]) }}</p>
                @if ($certificate)<a class="qc-btn" href="{{ $certificate }}">{{ __('qalam-courses::messages.view_certificate') }}</a>@endif
            @else
                <p style="margin:0">{{ __('qalam-courses::messages.your_progress', ['percent' => $progress]) }}</p>
                <div class="qc-bar" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="{{ $progress }}"><span style="width:{{ $progress }}%"></span></div>
                @if ($next)<a class="qc-btn" href="{{ $next->url() }}">{{ $progress > 0 ? __('qalam-courses::messages.continue') : __('qalam-courses::messages.start') }}</a>@endif
            @endif
        @elseif (! $member)
            <p style="margin:0 0 .6rem">{{ __('qalam-courses::messages.sign_in_first') }}</p>
            <a class="qc-btn" href="{{ $login }}">{{ __('qalam-courses::messages.sign_in') }}</a>
            <a class="qc-btn qc-btn--quiet" href="{{ $join }}">{{ __('qalam-courses::messages.join') }}</a>
        @elseif (! $allowed)
            <p style="margin:0 0 .6rem">{{ count($plans) ? __('qalam-courses::messages.plans_needed', ['plans' => implode('، ', $plans)]) : __('qalam-courses::messages.need_active') }}</p>
            <a class="qc-btn qc-btn--quiet" href="{{ $account }}">{{ __('qalam-courses::messages.my_account') }}</a>
        @else
            <form method="post" action="{{ $enroll }}" style="margin:0">
                @csrf
                <button type="submit" class="qc-btn">{{ __('qalam-courses::messages.enroll') }}</button>
            </form>
        @endif
    </div>

    <h2>{{ __('qalam-courses::messages.contents') }}</h2>
    @include('qalam-courses::outline', ['lessons' => $lessons, 'enrolled' => $enrollment && $allowed])
</div>
