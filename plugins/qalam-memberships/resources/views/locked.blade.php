<div class="qalam-members-locked" style="margin:1.5rem 0;padding:1.4rem;border:1px dashed rgba(0,0,0,.25);border-radius:.9rem;text-align:center;background:rgba(0,0,0,.02)">
    <div style="font-size:1.6rem" aria-hidden="true">🔒</div>
    @if ($member && $member->isActive())
        <p style="margin:.4rem 0 1rem">{{ __('qalam-memberships::messages.locked_plan') }}</p>
        <a href="{{ $account }}" style="display:inline-block;padding:.6rem 1.2rem;border-radius:.6rem;background:var(--q-primary,#0f3d3e);color:#fff;text-decoration:none;font-weight:700">{{ __('qalam-memberships::messages.upgrade') }}</a>
    @elseif ($member)
        <p style="margin:.4rem 0 1rem">{{ __('qalam-memberships::messages.locked_inactive') }}</p>
        <a href="{{ $account }}" style="display:inline-block;padding:.6rem 1.2rem;border-radius:.6rem;background:var(--q-primary,#0f3d3e);color:#fff;text-decoration:none;font-weight:700">{{ __('qalam-memberships::messages.account') }}</a>
    @else
        <p style="margin:.4rem 0 1rem">{{ __('qalam-memberships::messages.locked') }}</p>
        <a href="{{ $join }}" style="display:inline-block;padding:.6rem 1.2rem;border-radius:.6rem;background:var(--q-primary,#0f3d3e);color:#fff;text-decoration:none;font-weight:700">{{ __('qalam-memberships::messages.join') }}</a>
        <a href="{{ $login }}" style="display:inline-block;padding:.6rem 1.2rem;margin-inline-start:.4rem">{{ __('qalam-memberships::messages.login') }}</a>
    @endif
</div>
