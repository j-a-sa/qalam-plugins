<div class="qh">
    @include('qalam-helpdesk::styles')
    @if ($intro !== '')<p>{{ $intro }}</p>@endif
    {!! (string) \App\Plugins\Hooks::applyFilters('qalam-helpdesk.before_form', '', $locale) !!}
    <form method="post" action="{{ $action }}" enctype="multipart/form-data" data-qh-form>
        <h2>{{ __('qalam-helpdesk::messages.new_title') }}</h2>
        <label>{{ __('qalam-helpdesk::messages.name') }} <span class="qh-req" aria-hidden="true">*</span><input type="text" name="name" required maxlength="150" autocomplete="name"></label>
        <label>{{ __('qalam-helpdesk::messages.email') }} <span class="qh-req" aria-hidden="true">*</span><input type="email" name="email" required maxlength="190" autocomplete="email" dir="ltr"></label>
        @if (count($categories) > 0)
            <label>{{ __('qalam-helpdesk::messages.category') }}<select name="category"><option value="">—</option>@foreach ($categories as $category)<option value="{{ $category }}">{{ $category }}</option>@endforeach</select></label>
        @endif
        <label>{{ __('qalam-helpdesk::messages.subject') }} <span class="qh-req" aria-hidden="true">*</span><input type="text" name="subject" required maxlength="200"></label>
        <label>{{ __('qalam-helpdesk::messages.body') }} <span class="qh-req" aria-hidden="true">*</span><textarea name="body" required maxlength="{{ \QalamHelpdesk\Desk::BODY_MAX }}"></textarea></label>
        @if ($attachments)
            <label>{{ __('qalam-helpdesk::messages.file') }} <small>{{ __('qalam-helpdesk::messages.file_help', ['size' => (int) (\QalamHelpdesk\Desk::FILE_MAX_KB / 1024)]) }}</small><input type="file" name="file" accept=".pdf,.png,.jpg,.jpeg,.webp"></label>
        @endif
        <div class="qh-hp" aria-hidden="true"><label>Website <input type="text" name="_website" tabindex="-1" autocomplete="off"></label></div>
        <input type="hidden" name="_t" value="{{ $token }}">
        <input type="hidden" name="_locale" value="{{ $locale }}">
        {!! $captcha !!}
        <button type="submit">{{ __('qalam-helpdesk::messages.open_ticket') }}</button>
        <small>{{ __('qalam-helpdesk::messages.link_note') }}</small>
    </form>
    <form method="post" action="{{ $lookup }}" id="lookup">
        <h2>{{ __('qalam-helpdesk::messages.lookup_title') }}</h2>
        @if ($sent)<p class="qh-note qh-ok" role="status">{{ __('qalam-helpdesk::messages.lookup_sent') }}</p>@endif
        <label>{{ __('qalam-helpdesk::messages.email') }}<input type="email" name="email" required maxlength="190" autocomplete="email" dir="ltr"></label>
        <div class="qh-hp" aria-hidden="true"><label>Website <input type="text" name="_website" tabindex="-1" autocomplete="off"></label></div>
        <input type="hidden" name="_t" value="{{ $token }}">
        <input type="hidden" name="_locale" value="{{ $locale }}">
        <button type="submit" class="qh-quiet">{{ __('qalam-helpdesk::messages.lookup_send') }}</button>
    </form>
</div>
