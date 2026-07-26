<?php

namespace App\Services;

use App\Enums\PaymentStatus;
use App\Models\Order;
use App\Models\Payment;
use App\Models\PaymentLink;
use App\Models\Shipment;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Throwable;

class PayUPaymentVerificationService
{
    public function __construct(
        private readonly PayUService $payUService,
        private readonly PaymentSettlementService $settlementService,
    ) {}

    /**
     * @return array<string, int>
     */
    public function verifyAll(?int $limit = null, int $batchSize = 20): array
    {
        $query = PaymentLink::query()
            ->with(['order.shipment'])
            ->where('provider', 'payu')
            ->whereNotNull('link_id')
            ->where('link_id', '!=', '')
            ->latest('created_at')
            ->latest('id');

        if ($limit !== null) {
            $query->limit(max(1, $limit));
        }

        return $this->verifyLinks($query->get(), $batchSize);
    }

    /**
     * @return array<string, int>
     */
    public function verifyOrder(Order $order, ?string $linkId = null): array
    {
        $query = $order->paymentLinks()
            ->with(['order.shipment'])
            ->where('provider', 'payu')
            ->whereNotNull('link_id')
            ->where('link_id', '!=', '')
            ->latest('id');

        if ($linkId !== null && trim($linkId) !== '') {
            $query->where('link_id', trim($linkId));
        } else {
            $query->limit(1);
        }

        return $this->verifyLinks($query->get(), 1);
    }

    /**
     * @param  Collection<int, PaymentLink>  $paymentLinks
     * @return array<string, int>
     */
    public function verifyLinks(Collection $paymentLinks, int $batchSize = 20): array
    {
        $summary = $this->blankSummary();
        $batchSize = max(1, min($batchSize, 50));

        foreach ($paymentLinks->chunk($batchSize) as $chunk) {
            $txnids = $chunk
                ->pluck('link_id')
                ->filter()
                ->map(fn (mixed $value): string => (string) $value)
                ->values()
                ->all();

            if ($txnids === []) {
                continue;
            }

            try {
                $response = $this->payUService->verifyPayments($txnids);
            } catch (Throwable) {
                $summary['errors'] += count($txnids);

                continue;
            }

            $details = data_get($response, 'transaction_details', []);

            foreach ($chunk as $paymentLink) {
                $this->verifyLinkFromDetails($paymentLink, is_array($details) ? $details : [], $summary);
            }
        }

        return $summary;
    }

    /**
     * @param  array<string, mixed>  $details
     * @param  array<string, int>  $summary
     */
    private function verifyLinkFromDetails(PaymentLink $paymentLink, array $details, array &$summary): void
    {
        $summary['verified']++;

        $txnid = (string) $paymentLink->link_id;
        $detail = $details[$txnid] ?? null;

        if (! is_array($detail)) {
            $summary['failed_or_pending']++;

            return;
        }

        $status = strtolower((string) data_get($detail, 'status', ''));

        if (! in_array($status, ['success', 'paid', 'captured'], true)) {
            $summary['failed_or_pending']++;

            return;
        }

        $summary['success']++;

        $order = $paymentLink->order;

        if (! $order instanceof Order) {
            $summary['missing_order']++;

            return;
        }

        $paidAmount = round((float) (data_get($detail, 'amt') ?: data_get($detail, 'amount') ?: $paymentLink->amount), 2);

        if (abs($paidAmount - round((float) $paymentLink->amount, 2)) >= 0.01) {
            $summary['amount_mismatch']++;

            return;
        }

        $providerPaymentId = (string) (data_get($detail, 'mihpayid') ?: data_get($detail, 'bank_ref_num') ?: $txnid);
        $shipment = $order->shipment;
        $alreadySettled = (string) $paymentLink->status === 'paid'
            && $order->payment_status === PaymentStatus::Paid
            && $this->hasShiprocketHandoff($shipment);

        if ($alreadySettled) {
            $summary['already_settled']++;

            return;
        }

        DB::transaction(function () use ($paymentLink, $order, $txnid, $detail, $providerPaymentId, $paidAmount): void {
            Payment::updateOrCreate(
                ['provider' => 'payu', 'provider_payment_id' => $providerPaymentId],
                [
                    'order_id' => $order->id,
                    'provider_order_id' => $txnid,
                    'status' => PaymentStatus::Paid,
                    'amount' => $paidAmount,
                    'currency' => 'INR',
                    'raw_payload' => $detail + ['txnid' => $txnid, 'verified_by' => 'payu_ui'],
                    'paid_at' => now(),
                ],
            );

            $paymentLink->forceFill([
                'status' => 'paid',
                'paid_at' => now(),
                'raw_response' => $detail + ['txnid' => $txnid, 'verified_by' => 'payu_ui'],
            ])->save();
        });

        $payment = Payment::query()
            ->where('provider', 'payu')
            ->where('provider_payment_id', $providerPaymentId)
            ->firstOrFail();

        $settledOrder = $this->settlementService->settleSuccessfulPayment($order->refresh(), $payment);
        $settledShipment = $settledOrder->shipment ?: $settledOrder->shipment()->first();

        if ($this->hasShiprocketHandoff($settledShipment)) {
            $summary['shiprocket_created']++;
        } else {
            $summary['paid_without_shiprocket']++;
        }

        $summary['paid']++;
    }

    private function hasShiprocketHandoff(?Shipment $shipment): bool
    {
        return $shipment instanceof Shipment
            && (
                filled($shipment->shiprocket_order_id)
                || filled($shipment->shipment_id)
                || filled($shipment->awb_code)
            );
    }

    /**
     * @return array<string, int>
     */
    private function blankSummary(): array
    {
        return [
            'verified' => 0,
            'success' => 0,
            'paid' => 0,
            'shiprocket_created' => 0,
            'paid_without_shiprocket' => 0,
            'already_settled' => 0,
            'failed_or_pending' => 0,
            'amount_mismatch' => 0,
            'missing_order' => 0,
            'errors' => 0,
        ];
    }
}
