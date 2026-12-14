<div dir="{{ $dir }}" style="font-family:Tahoma,Arial,sans-serif;max-width:600px;margin:auto;color:#1f2937;line-height:1.7">
    <h2 style="margin:0 0 8px">{{ $card->recipient_name ? __('qalam-giftcards::messages.mail_hello', ['name' => $card->recipient_name], $locale) : __('qalam-giftcards::messages.mail_hello_plain', [], $locale) }}</h2>
    <p>{{ $card->sender_name && $card->kind === 'gift' ? __('qalam-giftcards::messages.mail_from', ['name' => $card->sender_name, 'amount' => $amount], $locale) : __('qalam-giftcards::messages.mail_body', ['amount' => $amount], $locale) }}</p>
    @if ($card->message)
        <blockquote style="margin:12px 0;padding:10px 14px;border-inline-start:4px solid #0f3d3e;background:#f3f4f6">{{ $card->message }}</blockquote>
    @endif
    <p style="margin:16px 0;text-align:center"><span style="display:inline-block;padding:12px 20px;border:2px dashed #0f3d3e;border-radius:10px;font-size:20px;font-weight:bold;letter-spacing:2px" dir="ltr">{{ $code }}</span></p>
    <p>{{ __('qalam-giftcards::messages.mail_how', [], $locale) }}</p>
    @if ($card->expires_at)<p>{{ __('qalam-giftcards::messages.mail_expires', ['date' => qalam_date($card->expires_at)], $locale) }}</p>@endif
    <p style="margin-top:20px"><a href="{{ $url }}" style="display:inline-block;padding:10px 20px;background:#0f3d3e;color:#fff;border-radius:8px;text-decoration:none">{{ __('qalam-giftcards::messages.mail_shop', [], $locale) }}</a></p>
</div>
