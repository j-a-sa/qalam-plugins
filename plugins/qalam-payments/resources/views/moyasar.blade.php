@extends('qalam-payments::layout')

@section('head')
<link rel="stylesheet" href="{{ $form }}.css">
@endsection

@section('content')
<p class="qp-amount">{{ $amount }}</p>
<p class="qp-note">{{ __('qalam-payments::messages.save_card_note') }}</p>
<div class="mysr-form"></div>
@endsection

@section('scripts')
<script nonce="{{ \App\Core\Security\Csp::nonce() }}" src="{{ $form }}.js"></script>
<script nonce="{{ \App\Core\Security\Csp::nonce() }}">
(function(){
try{Moyasar.init(@json($config));}catch(e){}
})();
</script>
@endsection
