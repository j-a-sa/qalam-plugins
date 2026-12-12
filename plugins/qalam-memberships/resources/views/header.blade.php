<a class="qm-header-link" href="{{ $url }}" style="display:inline-flex;align-items:center;gap:.35rem;padding:.35rem .6rem;white-space:nowrap;color:inherit;text-decoration:none;font-size:.9rem">
    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><circle cx="12" cy="8" r="4"/><path d="M4 21c1.5-4 4.5-6 8-6s6.5 2 8 6"/></svg>
    <span>{{ $member ? __('qalam-memberships::messages.account') : __('qalam-memberships::messages.login') }}</span>
</a>
