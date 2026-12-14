<div class="qgc">
    <div style="display:flex;gap:.5rem;align-items:flex-end">
        <label style="flex:1">{{ __('qalam-giftcards::messages.code_label') }}<input type="text" name="extras[giftcard]" data-qs-extra class="qs-input" autocomplete="off" dir="ltr" maxlength="40" placeholder="XXXX-XXXX-XXXX-XXXX"></label>
        <button type="button" class="qs-btn" data-qs-requote style="width:auto;padding-inline:1rem">{{ __('qalam-giftcards::messages.apply') }}</button>
    </div>
    @if ($credit)
        <label style="display:flex;gap:.5rem;align-items:center;font-weight:400;margin-top:.5rem"><input type="checkbox" name="extras[giftcard_credit]" value="1" data-qs-extra> {{ __('qalam-giftcards::messages.use_credit', ['amount' => $credit]) }}</label>
    @endif
    @if ($gifts)
        <details style="margin-top:.6rem">
            <summary style="cursor:pointer;font-weight:600">{{ __('qalam-giftcards::messages.gift_details') }}</summary>
            <p style="margin:.4rem 0;font-size:.9rem;opacity:.8">{{ __('qalam-giftcards::messages.gift_help') }}</p>
            <div class="qs-row">
                <label>{{ __('qalam-giftcards::messages.to_name') }}<input type="text" name="extras[gift_to_name]" data-qs-extra class="qs-input" maxlength="120"></label>
                <label>{{ __('qalam-giftcards::messages.to_email') }}<input type="email" name="extras[gift_to_email]" data-qs-extra class="qs-input" maxlength="160" dir="ltr"></label>
            </div>
            <label>{{ __('qalam-giftcards::messages.gift_message') }}<textarea name="extras[gift_message]" class="qs-input" rows="2" maxlength="500"></textarea></label>
        </details>
    @endif
</div>
