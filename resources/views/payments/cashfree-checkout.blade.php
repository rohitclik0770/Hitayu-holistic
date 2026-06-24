<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Cashfree Checkout</title>
    <link rel="stylesheet" href="/admin/css/bootstrap.min.css">
</head>
<body class="bg-light">
    <main class="container py-5">
        <div class="row justify-content-center">
            <div class="col-lg-6">
                <div class="card shadow-sm border-0">
                    <div class="card-body text-center p-5">
                        <h4 class="mb-2">Cashfree Checkout</h4>
                        <p class="text-muted mb-4">{{ $order->order_number }} / Rs. {{ number_format($paymentLink->amount, 2) }}</p>

                        @if ($isConfigured && $sessionId)
                            <h6 class="mb-2">Opening secure payment...</h6>
                            <p class="text-muted">Please wait while Cashfree opens.</p>
                            <button type="button" id="cashfreePayButton" class="btn btn-primary">Continue to Cashfree</button>
                        @elseif ($isConfigured)
                            <h6 class="mb-2">Payment session unavailable</h6>
                            <p class="text-muted mb-0">Please contact support to regenerate this payment link.</p>
                        @else
                            <h6 class="mb-2">Cashfree credentials required</h6>
                            <p class="text-muted mb-0">Please contact support to complete this payment.</p>
                        @endif
                    </div>
                </div>
            </div>
        </div>
    </main>

    @if ($isConfigured && $sessionId)
        <script src="https://sdk.cashfree.com/js/v3/cashfree.js"></script>
        <script>
            document.addEventListener('DOMContentLoaded', function() {
                var cashfree = Cashfree({ mode: @json($environment) });
                var checkout = function() {
                    cashfree.checkout({
                        paymentSessionId: @json($sessionId),
                        redirectTarget: '_self'
                    });
                };

                document.getElementById('cashfreePayButton').addEventListener('click', checkout);
                checkout();
            });
        </script>
    @endif
</body>
</html>
