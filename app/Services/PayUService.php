<?php

namespace App\Services;

use App\Models\Order;
use App\Models\PaymentLink;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

class PayUService
{
    public function __construct(
        private readonly PaymentService $paymentService,
    ) {}

    public function generatePaymentLink(Order $order, ?float $amount = null): PaymentLink
    {
        return $this->paymentService->createPaymentLink(
            $order,
            'payu',
            url('/payu/checkout/'.$order->id),
            $amount,
        );
    }

    /**
     * @return array<string, string>
     */
    public function checkoutPayload(Order $order, PaymentLink $paymentLink): array
    {
        $key = (string) config('services.payu.key');
        $salt = (string) config('services.payu.salt');
        $paymentLink = DB::transaction(function () use ($paymentLink): PaymentLink {
            $lockedPaymentLink = PaymentLink::query()
                ->whereKey($paymentLink->id)
                ->lockForUpdate()
                ->first();

            if (! $lockedPaymentLink instanceof PaymentLink) {
                return $paymentLink;
            }

            if (! $lockedPaymentLink->link_id) {
                $lockedPaymentLink->update(['link_id' => 'payu-'.$lockedPaymentLink->id.'-'.Str::random(8)]);
            }

            return $lockedPaymentLink;
        });
        $txnid = (string) $paymentLink->link_id;
        $amount = number_format((float) $paymentLink->amount, 2, '.', '');
        $productInfo = 'Order '.$order->order_number;
        $firstname = $order->customer?->name ?: 'Customer';
        $email = $order->customer?->email ?: 'customer'.$order->id.'@example.com';

        return [
            'key' => $key,
            'txnid' => $txnid,
            'amount' => $amount,
            'productinfo' => $productInfo,
            'firstname' => $firstname,
            'email' => $email,
            'phone' => $order->customer?->phone ?: '',
            'surl' => route('payu.response'),
            'furl' => route('payu.response'),
            'hash' => hash('sha512', implode('|', [
                $key,
                $txnid,
                $amount,
                $productInfo,
                $firstname,
                $email,
                '', '', '', '', '', '', '', '', '', '',
                $salt,
            ])),
        ];
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    public function responseHashIsValid(array $payload): bool
    {
        $salt = (string) config('services.payu.salt');
        $hash = (string) ($payload['hash'] ?? '');

        if ($salt === '' || $hash === '') {
            return false;
        }

        $hashParts = [
            $salt,
            (string) ($payload['status'] ?? ''),
            '', '', '', '', '', '', '', '', '', '',
            (string) ($payload['email'] ?? ''),
            (string) ($payload['firstname'] ?? ''),
            (string) ($payload['productinfo'] ?? ''),
            (string) ($payload['amount'] ?? ''),
            (string) ($payload['txnid'] ?? ''),
            (string) config('services.payu.key'),
        ];

        if (isset($payload['additionalCharges']) && $payload['additionalCharges'] !== '') {
            array_unshift($hashParts, (string) $payload['additionalCharges']);
        }

        $expected = hash('sha512', implode('|', $hashParts));

        return hash_equals($expected, $hash);
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    public function responseIsAuthentic(array $payload, PaymentLink $paymentLink): bool
    {
        $txnid = (string) ($payload['txnid'] ?? '');
        $amount = (float) ($payload['amount'] ?? 0);

        return $txnid !== ''
            && hash_equals((string) $paymentLink->link_id, $txnid)
            && abs($amount - (float) $paymentLink->amount) < 0.01
            && $this->responseHashIsValid($payload);
    }

    /**
     * @param  list<string>  $txnids
     * @return array<string, mixed>
     */
    public function verifyPayments(array $txnids): array
    {
        $txnids = array_values(array_filter(array_map(
            fn (string $txnid): string => trim($txnid),
            $txnids,
        )));

        if ($txnids === []) {
            return [];
        }

        $key = (string) config('services.payu.key');
        $salt = (string) config('services.payu.salt');
        $var1 = implode('|', $txnids);

        return Http::asForm()
            ->timeout(30)
            ->retry(2, 500, throw: false)
            ->post('https://info.payu.in/merchant/postservice.php?form=2', [
                'key' => $key,
                'command' => 'verify_payment',
                'var1' => $var1,
                'hash' => hash('sha512', $key.'|verify_payment|'.$var1.'|'.$salt),
            ])
            ->throw()
            ->json();
    }
}
