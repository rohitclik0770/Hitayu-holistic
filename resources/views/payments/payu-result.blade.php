<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Payment {{ $isPaid ? 'Successful' : 'Failed' }}</title>
    <link rel="stylesheet" href="/admin/css/bootstrap.min.css">
</head>
<body class="bg-light">
    <main class="container py-5">
        <div class="row justify-content-center">
            <div class="col-lg-6">
                <div class="card shadow-sm border-0">
                    <div class="card-body text-center p-5">
                        <div class="rounded-circle d-inline-flex align-items-center justify-content-center bg-{{ $isPaid ? 'success' : 'danger' }} text-white mb-3" style="width: 64px; height: 64px;">
                            {{ $isPaid ? 'OK' : '!' }}
                        </div>
                        <h4 class="mb-2">Payment {{ $isPaid ? 'Successful' : 'Failed' }}</h4>
                        <p class="text-muted mb-1">{{ $order?->order_number ? 'Order '.$order->order_number : 'Your payment response has been received.' }}</p>
                        @if ($paymentLink)
                            <p class="mb-0">Amount: Rs. {{ number_format($paymentLink->amount, 2) }}</p>
                        @endif
                    </div>
                </div>
            </div>
        </div>
    </main>
</body>
</html>
