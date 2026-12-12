# Qalam Captcha

Bot protection for Qalam sites, with one setting to choose the method:

| Method | Keys | Visitor sees |
|---|---|---|
| Qalam proof of work (default) | none | "Verified" badge, no puzzle |
| Qalam image code | none | digits or letters to type |
| Qalam sum | none | a small sum to answer |
| Cloudflare Turnstile | site + secret | usually nothing, sometimes a click |
| Google reCAPTCHA v2 | site + secret | "I'm not a robot" box |
| Google reCAPTCHA v3 | site + secret | nothing (score) |
| hCaptcha | site + secret | checkbox / puzzle |

Qalam's own methods send nothing to outside services. Answers work once and expire after 10 minutes.

## Using it from another plugin

Both filters are safe to call when this plugin is not installed: the widget is `''` and the check is `null`.

```php
use App\Plugins\Hooks;

// In the form (Blade: {!! $captcha !!}, Twig: {{ captcha|raw }}), before the submit button:
$captcha = (string) Hooks::applyFilters('captcha.widget', '', 'my-plugin');

// In the controller that receives the form:
$result = Hooks::applyFilters('captcha.verify', null, $request, 'my-plugin');

if (is_string($result)) {
    return response()->json(['ok' => false, 'message' => $result], 422);
}
// true: passed, null: no captcha for this form
```

The context names a form. Built-in contexts have their own switch in the settings (`forms`, `comments`, `newsletter`, `members.login`, `members.join`, `members.forgot`, `bookings`, `store.checkout`); any other context follows "Protect other plugins' forms".

Forms that post with `fetch()` need nothing extra: the script holds the submit until an answer is ready, then lets the page's own handler run, and gives the form a fresh answer afterwards. Call `QalamCaptcha.scan()` after adding a form to the page later, and `QalamCaptcha.reset(form)` to start a form's check over.

## Spam filter

Besides the captcha, the plugin checks what people write, on the site itself (no outside service). Each check has its own setting: too many links, a link in the name, short links, `[url=]` or `<a href>` markup, blocked words and phrases, blocked and disposable email domains, the same text sent more than N times in 24 hours across the site, too many messages from one IP address per form in 10 minutes, and (off by default) text mostly in an alphabet other than Arabic or Latin. Spam is held for review where the caller can hold it, otherwise refused with a general message; floods are always refused. The "Spam filter" page under System counts what was blocked in the last 30 days.

Call it after your own validation, just before saving:

```php
use App\Plugins\Hooks;

$spam = Hooks::applyFilters('spam.check', null, [
    'context' => 'my-plugin',
    'text' => ['message' => $message],
    'name' => $name,
    'email' => $email,
    'url' => $website,
    'ip' => (string) $request->ip(),
    'user_agent' => (string) $request->userAgent(),
    'hold' => true,
]);

if (is_array($spam) && $spam['spam']) {
    if ($spam['action'] === 'hold') {
        // save it as spam/pending; $spam['reasons'] holds keys such as "links", $spam['labels'] the translated text
    } else {
        return response()->json(['ok' => false, 'message' => $spam['message']], 422);
    }
}
```

`text` is a string or an array of field values; every other key is optional. Pass `'hold' => true` only when your plugin keeps flagged items for review. The result is `null` when Qalam Captcha is inactive or the filter is off, otherwise an array with `status` (`ham`/`spam`), `spam`, `action` (`hold`/`reject`/`null`), `score`, `reasons`, `labels` and `message`. Each call counts as a submission for the repeat and rate checks, so call it once per submission.

## Content-Security-Policy

With a CSP (Qalam Security), allow the provider in use: `challenges.cloudflare.com` (script-src, frame-src, connect-src) for Turnstile; `www.google.com` and `www.gstatic.com` for reCAPTCHA; `js.hcaptcha.com`, `hcaptcha.com` and `*.hcaptcha.com` for hCaptcha. Qalam's own methods load `/qalam-captcha/captcha.js` (`script-src 'self'`), fetch `/qalam-captcha/challenge` (`connect-src 'self'`), show the image or sum as a `data:` image (`img-src data:`) and add a small `<style>` element (`style-src 'unsafe-inline'`). Qalam Security's default policy already allows all of these.

## Behind Cloudflare or another proxy

Challenges are limited to 40 a minute per visitor IP address. Behind a proxy, set `QALAM_TRUSTED_PROXIES` (see the Qalam docs) so the limit applies to each visitor rather than to the proxy's address.
