<div class="qc">
    @include('qalam-courses::styles')
    <h1 class="q-article__title">{{ $title ?? '' }}</h1>
    @if ($intro !== '')<p>{{ $intro }}</p>@endif
    @if (count($courses) === 0)
        <p class="qc-note qc-warn">{{ __('qalam-courses::messages.none') }}</p>
    @else
        <div class="qc-grid">
            @foreach ($courses as $course)
                <a class="qc-card" href="{{ $course['url'] }}">
                    @if ($course['image'])<img src="{{ $course['image'] }}" alt="" loading="lazy">@endif
                    <div>
                        <h2>{{ $course['title'] }}</h2>
                        @if ($course['summary'] !== '')<p>{{ $course['summary'] }}</p>@endif
                        <span class="qc-meta">
                            <span class="qc-tag">{{ trans_choice('qalam-courses::messages.lessons_count', $course['lessons'], ['count' => $course['lessons']]) }}</span>
                            @if ($course['level'])<span class="qc-tag">{{ $course['level'] }}</span>@endif
                        </span>
                    </div>
                </a>
            @endforeach
        </div>
    @endif
</div>
