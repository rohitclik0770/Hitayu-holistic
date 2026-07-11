<?php

namespace App\Services;

use Illuminate\Http\Request;

class IvrCallSearchSuggestionService
{
    public function __construct(
        private readonly IvrCallQueueFilterService $queueFilter,
        private readonly IvrCallPageOptionsService $pageOptions,
        private readonly StaffDataScopeService $staffDataScope,
    ) {}

    /**
     * @return list<array<string, mixed>>
     */
    public function suggestions(Request $request): array
    {
        $term = trim((string) $request->query('q', ''));
        $type = (string) $request->query('type', 'queue');

        if (mb_strlen($term) < 2) {
            return [];
        }

        if ($type === 'customers') {
            return $this->pageOptions->searchCustomers($term);
        }

        $filters = $this->queueFilter->filters($request);
        unset($filters['search']);
        $filters = ['status' => ''] + $filters + ['search' => $term];

        $calls = $this->queueFilter->filteredCallsQuery($filters, $this->staffDataScope)
            ->with('customer', 'order')
            ->orderByDesc('started_at')
            ->limit(30)
            ->get();

        $seen = [];
        $results = [];

        foreach ($calls as $call) {
            $key = $call->customer_number ?: 'call-'.$call->id;

            if (isset($seen[$key])) {
                continue;
            }

            $seen[$key] = true;

            $results[] = [
                'name' => $call->customer?->name ?: 'Unknown customer',
                'phone' => $call->customer_number,
                'order' => $call->order?->order_number,
                'reference' => $call->call_reference,
                'value' => $call->customer_number ?: (string) $call->call_reference,
            ];

            if (count($results) >= 8) {
                break;
            }
        }

        foreach ($this->pageOptions->searchCustomers($term, 8) as $customer) {
            if (count($results) >= 8) {
                break;
            }

            $key = 'customer-'.$customer['id'];

            if (isset($seen[$key])) {
                continue;
            }

            $results[] = [
                'name' => $customer['name'] ?: 'Unknown customer',
                'phone' => $customer['phone'],
                'order' => null,
                'reference' => 'Customer',
                'value' => $customer['phone'] ?: ($customer['email'] ?: $customer['name']),
            ];
        }

        return $results;
    }
}
