<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Payment {{ $isPaid ? 'Successful' : (($isExpired ?? false) ? 'Expired' : 'Failed') }}</title>
    <link rel="stylesheet" href="/admin/css/bootstrap.min.css">
</head>
<body class="bg-light">
    <main class="container py-5">
        <div class="row justify-content-center">
            <div class="col-lg-6">
                <div class="card shadow-sm border-0">
                    <div class="card-body text-center p-5">
                        @php
                            $rawResponse = $paymentLink && is_array($paymentLink->raw_response) ? $paymentLink->raw_response : [];
                            $transactionId = $payment?->trackingReference() ?: (string) data_get($rawResponse, 'mihpayid', '');
                            $linkReference = $paymentLink?->providerReference() ?: (string) data_get($rawResponse, 'txnid', '');
                            $statusText = $isPaid ? 'Successful' : (($isExpired ?? false) ? 'Expired' : 'Failed');
                            $statusClass = $isPaid ? 'success' : 'danger';
                        @endphp

                        <div class="rounded-circle d-inline-flex align-items-center justify-content-center bg-{{ $statusClass }} text-white mb-3" style="width: 64px; height: 64px;">
                            {{ $isPaid ? 'OK' : '!' }}
                        </div>
                        <h4 class="mb-2">Payment {{ $statusText }}</h4>
                        <p class="text-muted mb-3">{{ $resultMessage ?? 'Your payment response has been received.' }}</p>
                        <p class="text-muted mb-1">{{ $order?->order_number ? 'Order '.$order->order_number : 'Your payment response has been received.' }}</p>
                        @if ($paymentLink)
                            <p class="mb-3">Amount: Rs. {{ number_format($paymentLink->amount, 2) }}</p>
                        @endif
                        @if ($paymentLink || $payment || $transactionId !== '' || $linkReference !== '')
                            <div class="border rounded-3 text-start p-3 bg-light">
                                <div class="d-flex justify-content-between gap-3 mb-2">
                                    <span class="text-muted">Payment Status</span>
                                    <strong>{{ $statusText }}</strong>
                                </div>
                                <div class="d-flex justify-content-between gap-3 mb-2">
                                    <span class="text-muted">PayU Transaction ID</span>
                                    <strong>{{ $transactionId !== '' ? $transactionId : '-' }}</strong>
                                </div>
                                <div class="d-flex justify-content-between gap-3">
                                    <span class="text-muted">Link Reference</span>
                                    <strong>{{ $linkReference !== '' ? $linkReference : '-' }}</strong>
                                </div>
                            </div>
                        @endif
                    </div>
                </div>
            </div>
        </div>
    </main>
</body>
</html>
