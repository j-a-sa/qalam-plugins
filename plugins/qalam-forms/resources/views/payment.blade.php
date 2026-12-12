<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}" dir="{{ $dir }}">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex">
<title>{{ $form?->name }}</title>
<style>
body{font-family:system-ui,-apple-system,"Segoe UI",Tahoma,sans-serif;background:#f9fafb;color:#111827;margin:0}
.qf-pay{max-width:520px;margin:3rem auto;padding:0 1rem}
.qf-pay-card{background:#fff;border:1px solid #e5e7eb;border-radius:.75rem;padding:1.5rem}
.qf-pay h1{font-size:1.25rem;margin:0 0 1rem}
.qf-pay-note{padding:.8rem 1rem;border-radius:.6rem;margin:0 0 1rem}
.qf-pay-ok{background:#ecfdf3;color:#166534}
.qf-pay-wait{background:#fffbeb;color:#92400e}
.qf-pay dl{display:grid;grid-template-columns:auto 1fr;gap:.4rem 1rem;margin:0 0 1rem}
.qf-pay dt{font-weight:600}
.qf-pay dd{margin:0}
.qf-pay-btn{display:block;box-sizing:border-box;text-align:center;padding:.8rem 1rem;margin:.5rem 0;border-radius:.5rem;background:#111827;color:#fff;text-decoration:none;font-weight:600}
.qf-pay-link{display:inline-block;margin-top:.5rem;color:#374151}
</style>
</head>
<body>
<main class="qf-pay">
<div class="qf-pay-card">
<h1>{{ $form?->name }}</h1>
<p class="qf-pay-note {{ $paid ? 'qf-pay-ok' : 'qf-pay-wait' }}" role="status">{{ $message }}</p>
<dl>
<dt>{{ __('qalam-forms::messages.payment_amount') }}</dt><dd dir="ltr" style="text-align:start">{{ $amount }}</dd>
<dt>{{ __('qalam-forms::messages.payment_status') }}</dt><dd>{{ $submission->paymentLabel() }}</dd>
@if ($paid && filled($submission->payment_reference))
<dt>{{ __('qalam-forms::messages.payment_reference') }}</dt><dd dir="ltr" style="text-align:start">{{ $submission->payment_reference }}</dd>
@endif
</dl>
@if ($retry)
<a class="qf-pay-btn" href="{{ $retry }}">{{ __('qalam-forms::messages.payment_retry') }}</a>
@endif
<a class="qf-pay-link" href="{{ $back }}">{{ __('qalam-forms::messages.back') }}</a>
</div>
</main>
</body>
</html>
