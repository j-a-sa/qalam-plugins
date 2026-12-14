<div dir="{{ $dir }}" style="font-family:Tahoma,Arial,sans-serif;max-width:600px;margin:auto;color:#1f2937;line-height:1.7">
    <h2 style="margin:0 0 8px">{{ $admin ? __('qalam-store::messages.mail_admin_title', ['number' => $order->number]) : __('qalam-store::messages.mail_customer_title', ['name' => \QalamStore\Mailer::plainName((string) $order->customer_name)], $order->locale) }}</h2>
    <p style="margin:0 0 16px">{{ __('qalam-store::messages.order_number', [], $order->locale) }}: <strong dir="ltr">{{ $order->number }}</strong></p>
    <table style="width:100%;border-collapse:collapse;margin-bottom:16px">
        @foreach ($items as $item)
            <tr><td style="padding:6px 0;border-bottom:1px solid #eee">{{ $item['name'] }} × {{ $item['quantity'] }}</td><td style="padding:6px 0;border-bottom:1px solid #eee;text-align:end">{{ $item['total'] }}</td></tr>
        @endforeach
        @if (! empty($discount))
            <tr><td style="padding:6px 0">{{ __('qalam-store::messages.discount', [], $order->locale) }}</td><td style="padding:6px 0;text-align:end">{{ $discount }}</td></tr>
        @endif
        <tr><td style="padding:8px 0;font-weight:bold">{{ __('qalam-store::messages.total', [], $order->locale) }}</td><td style="padding:8px 0;font-weight:bold;text-align:end">{{ $total }}</td></tr>
        @foreach ($tenders ?? [] as $row)
            <tr><td style="padding:6px 0">{{ $row['label'] }}</td><td style="padding:6px 0;text-align:end">{{ $row['amount'] }}</td></tr>
        @endforeach
        @if (! empty($amount_due))
            <tr><td style="padding:8px 0;font-weight:bold">{{ __('qalam-store::messages.amount_due', [], $order->locale) }}</td><td style="padding:8px 0;font-weight:bold;text-align:end">{{ $amount_due }}</td></tr>
        @endif
    </table>
    <p>{{ __('qalam-store::messages.payment', [], $order->locale) }}: {{ $method }}</p>
    @if ($admin)
        <p>{{ $order->customer_name }} · <span dir="ltr">{{ $order->phone }}</span> @if ($order->email)· {{ $order->email }}@endif</p>
        <p>{{ implode($dir === 'rtl' ? '، ' : ', ', array_filter((array) $order->address)) }}</p>
        @if ($order->notes)<p>{{ $order->notes }}</p>@endif
    @else
        {!! $instructions !!}
    @endif
    <p style="margin-top:20px"><a href="{{ $url }}" style="display:inline-block;padding:10px 20px;background:#0f3d3e;color:#fff;border-radius:8px;text-decoration:none">{{ __('qalam-store::messages.view_order', [], $order->locale) }}</a></p>
</div>
