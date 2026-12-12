@extends('qalam-payments::layout')

@section('head')
<script nonce="{{ \App\Core\Security\Csp::nonce() }}">var wpwlOptions={locale:@json($locale),style:"card"};</script>
<script nonce="{{ \App\Core\Security\Csp::nonce() }}" src="{{ $script }}"></script>
@endsection

@section('content')
<p class="qp-amount">{{ $amount }}</p>
<form action="{{ $action }}" class="paymentWidgets" data-brands="{{ $brands }}"></form>
@endsection
