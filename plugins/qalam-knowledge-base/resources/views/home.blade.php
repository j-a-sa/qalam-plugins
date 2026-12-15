<div class="qkb">
    @include('qalam-knowledge-base::styles')
    <h1>{{ $title }}</h1>
    @if ($intro !== '')<p class="qkb-intro">{{ $intro }}</p>@endif
    @include('qalam-knowledge-base::search-form', ['query' => ''])
    @if ($categories->isEmpty() && $popular->isEmpty())
        <p class="qkb-empty">{{ __('qalam-knowledge-base::messages.empty') }}</p>
    @endif
    @if ($categories->isNotEmpty())
        <ul class="qkb-cats">
            @foreach ($categories as $category)
                <li><a href="{{ \QalamKnowledgeBase\KnowledgeBase::categoryUrl($category, $locale) }}"><b>{{ $category->name }}</b><span>@if (filled($category->description)){{ $category->description }} · @endif{{ trans_choice('qalam-knowledge-base::messages.article_count', $category->articles_count, ['count' => $category->articles_count]) }}</span></a></li>
            @endforeach
        </ul>
    @endif
    @if ($popular->isNotEmpty())
        <h2>{{ __('qalam-knowledge-base::messages.popular') }}</h2>
        @include('qalam-knowledge-base::list', ['articles' => $popular])
    @endif
    @include('qalam-knowledge-base::support')
</div>
