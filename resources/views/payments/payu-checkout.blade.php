<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>PayU Checkout</title>
    <link rel="stylesheet" href="/admin/css/bootstrap.min.css">
</head>
<body class="bg-light">
    <main class="container py-5">
        <div class="row justify-content-center">
            <div class="col-lg-6">
                <div class="card shadow-sm border-0">
                    <div class="card-body text-center p-5">
                        <h4 class="mb-2">PayU Checkout</h4>
                        <p class="text-muted mb-4">{{ $order->order_number }} / Rs. {{ number_format($paymentLink->amount, 2) }}</p>

                        @php
                            $rawResponse = is_array($paymentLink->raw_response) ? $paymentLink->raw_response : [];
                            $transactionId = $payment?->trackingReference() ?: (string) data_get($rawResponse, 'mihpayid', '');
                            $linkReference = $paymentLink->providerReference();
                            $isAlreadyPaid = ($payment ?? null) || ($orderAlreadyPaid ?? false) || $paymentLink->effectiveStatus() === 'paid';
                        @endphp

                        @if ($isAlreadyPaid)
                            <div class="rounded-circle d-inline-flex align-items-center justify-content-center bg-success text-white mb-3" style="width: 64px; height: 64px;">
                                OK
                            </div>
                            <h6 class="mb-2 text-success">This payment link has already been used successfully.</h6>
                            <p class="text-muted mb-3">Payment Status: Successful</p>
                            <div class="border rounded-3 text-start p-3 bg-light">
                                <div class="d-flex justify-content-between gap-3 mb-2">
                                    <span class="text-muted">PayU Transaction ID</span>
                                    <strong>{{ $transactionId !== '' ? $transactionId : '-' }}</strong>
                                </div>
                                <div class="d-flex justify-content-between gap-3">
                                    <span class="text-muted">Link Reference</span>
                                    <strong>{{ $linkReference }}</strong>
                                </div>
                            </div>
                        @elseif ($isExpired ?? false)
                            <h6 class="mb-2 text-danger">Payment link expired</h6>
                            <p class="text-muted mb-0">This payment link was valid for 3 hours. Please contact support for a fresh link.</p>
                        @elseif (! ($canOpenForPayment ?? true))
                            <h6 class="mb-2 text-danger">Payment link not available</h6>
                            <p class="text-muted mb-0">This link is {{ strtolower($paymentLink->statusLabel()) }} and can only be opened while payment is pending.</p>
                        @elseif ($isConfigured)
                            <h6 class="mb-2">Redirecting to secure payment...</h6>
                            <p class="text-muted">Please wait while PayU opens.</p>
                            <form id="payuCheckoutForm" method="POST" action="{{ $payuUrl }}">
                                @foreach ($payload as $key => $value)
                                    <input type="hidden" name="{{ $key }}" value="{{ $value }}">
                                @endforeach
                            </form>
                            <button type="button" class="btn btn-primary" onclick="document.getElementById('payuCheckoutForm').submit();">
                                Continue to PayU
                            </button>
                        @else
                            <h6 class="mb-2">PayU credentials required</h6>
                            <p class="text-muted mb-0">Please contact support to complete this payment.</p>
                        @endif
                    </div>
                </div>
            </div>
        </div>
    </main>

    @if ($isConfigured && ($canOpenForPayment ?? true) && ! ($isExpired ?? false))
        <script>
            document.addEventListener('DOMContentLoaded', function() {
                document.getElementById('payuCheckoutForm').submit();
            });
        </script>
    @endif
</body>
</html>
