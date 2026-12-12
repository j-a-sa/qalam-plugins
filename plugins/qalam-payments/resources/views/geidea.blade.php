@extends('qalam-payments::layout')

@section('content')
<p class="qp-amount">{{ $amount }}</p>
<p class="qp-note">{{ __('qalam-payments::messages.geidea_note') }}</p>
<button type="button" class="qp-btn" id="qp-geidea">{{ __('qalam-payments::messages.pay_now') }}</button>
@endsection

@section('scripts')
<script nonce="{{ \App\Core\Security\Csp::nonce() }}" src="{{ $script }}"></script>
<script nonce="{{ \App\Core\Security\Csp::nonce() }}">
(function(){
var back=@json($action);
function done(data){var id=data&&data.orderId?String(data.orderId):"";window.location.href=back+(id?"?order="+encodeURIComponent(id):"");}
function open(){try{new GeideaCheckout(done,done,done).startPayment(@json($session));}catch(e){}}
document.getElementById("qp-geidea").addEventListener("click",open);
open();
})();
</script>
@endsection
