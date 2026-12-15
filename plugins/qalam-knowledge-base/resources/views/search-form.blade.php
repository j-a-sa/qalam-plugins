<form class="qkb-search" method="get" action="{{ \QalamKnowledgeBase\KnowledgeBase::searchUrl($locale) }}" role="search">
    <label for="qkb-q" class="sr-only" style="position:absolute;width:1px;height:1px;overflow:hidden;clip:rect(0,0,0,0)">{{ __('qalam-knowledge-base::messages.search') }}</label>
    <input id="qkb-q" type="search" name="q" value="{{ $query ?? '' }}" maxlength="200" placeholder="{{ __('qalam-knowledge-base::messages.search_placeholder') }}">
    <button type="submit">{{ __('qalam-knowledge-base::messages.search') }}</button>
</form>
