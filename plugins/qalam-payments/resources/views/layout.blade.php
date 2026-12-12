<!doctype html>
<html lang="{{ app()->getLocale() }}" dir="{{ app()->getLocale() === 'ar' ? 'rtl' : 'ltr' }}">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex">
<title>{{ __('qalam-payments::messages.title', ['number' => $order->number]) }}</title>
<style>
body{margin:0;background:#f6f7f9;color:#1f2937;font-family:system-ui,-apple-system,"Segoe UI",Tahoma,sans-serif;line-height:1.6}
.qp{max-width:520px;margin:2rem auto;padding:0 1rem}
.qp-card{background:#fff;border:1px solid #e5e7eb;border-radius:.75rem;padding:1.5rem}
.qp h1{font-size:1.2rem;margin:0 0 .25rem}
.qp-amount{font-size:1.5rem;font-weight:700;margin:0 0 1rem}
.qp-btn{display:block;box-sizing:border-box;text-align:center;padding:.8rem 1rem;margin:.5rem 0;border-radius:.5rem;background:#111827;color:#fff;text-decoration:none;font-weight:600;border:0;width:100%;font-size:1rem;cursor:pointer}
.qp-link{display:inline-block;margin-top:1rem;color:#4b5563}
.qp-note{color:#4b5563;font-size:.9rem}
</style>
@yield('head')
</head>
<body>
<main class="qp">
<div class="qp-card">
<h1>{{ __('qalam-payments::messages.title', ['number' => $order->number]) }}</h1>
@yield('content')
</div>
<a class="qp-link" href="{{ $order->url() }}">{{ __('qalam-payments::messages.back_to_order') }}</a>
</main>
@yield('scripts')
</body>
</html>
