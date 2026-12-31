@extends(theme_view('layouts.master'))

@section('title', __('Pay with Nano'))

@section('content')
    <div class="container" style="padding: 40px 15px; text-align: center;">
        @if ($state === 'paid')
            <h2>{{ __('Payment received') }}</h2>
            <p>{{ __('Order number') }}: {{ $payment->order->order_number }}</p>
        @elseif ($state === 'late')
            <h2>{{ __('Your payment arrived after the order was cancelled') }}</h2>
            <p>{{ __('Please contact us with order number :number.', ['number' => $payment->order->order_number]) }}</p>
        @elseif ($state === 'cancelled')
            <h2>{{ __('This order was cancelled') }}</h2>
            <p>{{ __('Please do not send a payment for it.') }}</p>
        @elseif ($payment->expires_at->isPast())
            <h2>{{ __('The time to pay has run out') }}</h2>
            <p>{{ __('Please do not send a payment now. If you already paid, this page will update shortly.') }}</p>
        @else
            <h2>{{ __('Pay with Nano') }}</h2>
            <p>{{ __('Order number') }}: {{ $payment->order->order_number }}</p>
            <p><a href="{{ $payment->uri() }}"><img src="{{ $qr }}" width="240" height="240" alt="{{ __('Nano payment QR code') }}"></a></p>
            <p><strong>{{ $payment->amountXno() }} XNO</strong></p>
            <p style="word-break: break-all;"><code>{{ $payment->account }}</code></p>
            <p>{{ __('Send exactly this amount in one payment. Any other amount cannot be matched to your order.') }}</p>
            <p>{{ __('Pay before :time.', ['time' => $payment->expires_at->format('H:i T')]) }}</p>
            <p><a class="btn btn-default" href="{{ $payment->uri() }}">{{ __('Open in wallet') }}</a></p>
        @endif
    </div>

    @if ($state === 'waiting')
        <script>
            (function () {
                var expiresIn = {{ (int) max(0, now()->diffInSeconds($payment->expires_at)) }};
                if (expiresIn > 0) {
                    setTimeout(function () { location.reload(); }, (expiresIn + 1) * 1000);
                }
                setInterval(function () {
                    fetch(@json(route('nano.status', $payment)), {headers: {Accept: 'application/json'}})
                        .then(function (response) { return response.json(); })
                        .then(function (data) {
                            if (data.state && data.state !== 'waiting') {
                                location.reload();
                            }
                        })
                        .catch(function () {});
                }, 6000);
            })();
        </script>
    @endif
@endsection
