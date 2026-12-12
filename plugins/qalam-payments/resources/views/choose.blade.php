@extends('qalam-payments::layout')

@section('content')
<p class="qp-amount">{{ $amount }}</p>
<p class="qp-note">{{ __('qalam-payments::messages.choose_card') }}</p>
@foreach ($choices as $choice)
<a class="qp-btn" href="{{ $choice['url'] }}">{{ $choice['label'] }}</a>
@endforeach
@endsection
