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

                        @if ($isConfigured)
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

    @if ($isConfigured)
        <script>
            document.addEventListener('DOMContentLoaded', function() {
                document.getElementById('payuCheckoutForm').submit();
            });
        </script>
    @endif
</body>
</html>
