<div class="qkb">
    @include('qalam-knowledge-base::styles')
    <ol class="qkb-crumbs">
        <li><a href="{{ \QalamKnowledgeBase\KnowledgeBase::home($locale) }}">{{ \QalamKnowledgeBase\KnowledgeBase::title($locale) }}</a></li>
        @if ($article->category)<li><a href="{{ \QalamKnowledgeBase\KnowledgeBase::categoryUrl($article->category, $locale) }}">{{ $article->category->name }}</a></li>@endif
    </ol>
    <h1>{{ $article->title }}</h1>
    <p class="qkb-meta">{{ __('qalam-knowledge-base::messages.updated', ['date' => qalam_date($article->updated_at)]) }}</p>
    <div class="qkb-body">{!! $html !!}</div>
    <section class="qkb-vote" id="qkb-feedback" aria-live="polite">
        @if ($voted)
            <p>{{ __('qalam-knowledge-base::messages.thanks') }}</p>
        @else
            <form method="post" action="{{ $vote }}">
                <p>{{ __('qalam-knowledge-base::messages.was_helpful') }}</p>
                @if ($comments)
                    <label>{{ __('qalam-knowledge-base::messages.comment') }}<textarea name="comment" maxlength="1000"></textarea></label>
                @endif
                <div class="qkb-hp" aria-hidden="true"><label>Website <input type="text" name="_website" tabindex="-1" autocomplete="off"></label></div>
                <input type="hidden" name="_t" value="{{ $token }}">
                <input type="hidden" name="_locale" value="{{ $locale }}">
                <div class="qkb-buttons">
                    <button type="submit" name="helpful" value="1">{{ __('qalam-knowledge-base::messages.yes') }}</button>
                    <button type="submit" name="helpful" value="0" class="qkb-no">{{ __('qalam-knowledge-base::messages.no') }}</button>
                </div>
            </form>
        @endif
    </section>
    @if ($related->isNotEmpty())
        <h2>{{ __('qalam-knowledge-base::messages.related') }}</h2>
        @include('qalam-knowledge-base::list', ['articles' => $related])
    @endif
    @include('qalam-knowledge-base::support')
</div>
