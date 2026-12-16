@php($support = \QalamKnowledgeBase\KnowledgeBase::supportUrl($locale))
@if ($support)
    <p class="qkb-help">{{ __('qalam-knowledge-base::messages.still_need_help') }} <a href="{{ $support }}">{{ __('qalam-knowledge-base::messages.contact_support') }}</a></p>
@endif
