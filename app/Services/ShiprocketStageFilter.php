<?php

namespace App\Services;

use App\Enums\ShipmentStatus;
use Illuminate\Database\Eloquent\Builder;

class ShiprocketStageFilter
{
    /**
     * @param  Builder<\App\Models\Shipment>  $query
     */
    public function apply(Builder $query, string $stage): void
    {
        if ($stage === 'all') {
            return;
        }

        $statuses = ShipmentStatus::valuesForShiprocketStage($stage);

        if ($statuses === []) {
            return;
        }

        $query->where(function (Builder $query) use ($stage, $statuses): void {
            $query->where(function (Builder $query) use ($stage, $statuses): void {
                $query->whereIn('current_status', $statuses);
                $this->whereNoConflictingRawStatus($query, $stage);
            });

            $query->orWhere(function (Builder $query) use ($stage): void {
                $this->whereRawStatusForStage($query, $stage);
            });
        });
    }

    /**
     * @param  Builder<\App\Models\Shipment>  $query
     */
    private function whereNoConflictingRawStatus(Builder $query, string $stage): void
    {
        $patterns = $this->patternsExcept($stage);

        $query->where(function (Builder $query) use ($patterns): void {
            $query->whereNull('current_shipping_status')
                ->orWhere(function (Builder $query) use ($patterns): void {
                    foreach ($patterns as $pattern) {
                        $query->where('current_shipping_status', 'not like', $pattern);
                    }
                });
        });
    }

    /**
     * @param  Builder<\App\Models\Shipment>  $query
     */
    private function whereRawStatusForStage(Builder $query, string $stage): void
    {
        $patterns = $this->patternsFor($stage);

        if ($patterns === []) {
            $query->whereRaw('1 = 0');

            return;
        }

        $query->where(function (Builder $query) use ($patterns): void {
            foreach ($patterns as $pattern) {
                $query->orWhere('current_shipping_status', 'like', $pattern);
            }
        });

        foreach ($this->excludedPatternsFor($stage) as $pattern) {
            $query->where('current_shipping_status', 'not like', $pattern);
        }
    }

    /**
     * @return list<string>
     */
    private function patternsExcept(string $stage): array
    {
        return collect(array_keys(ShipmentStatus::shiprocketStages()))
            ->reject(fn (string $key): bool => in_array($key, [$stage, 'all'], true))
            ->flatMap(fn (string $key): array => $this->patternsFor($key))
            ->unique()
            ->values()
            ->all();
    }

    /**
     * @return list<string>
     */
    private function excludedPatternsFor(string $stage): array
    {
        return in_array($stage, ['delivered', 'in-transit'], true)
            ? $this->patternsFor('rto')
            : [];
    }

    /**
     * @return list<string>
     */
    private function patternsFor(string $stage): array
    {
        return match ($stage) {
            'new' => ['%new%', '%created%', '%pending%'],
            'ready-to-ship' => ['%ready%ship%', '%ready%pick%', '%awb%assigned%', '%label%generated%'],
            'pickups-manifests' => ['%manifest%', '%pickup%', '%picked%', '%shipped%'],
            'in-transit' => [
                '%in transit%',
                '%in_transit%',
                '%transit%',
                '%out for delivery%',
                '%attempted delivery%',
                '%undeliver%',
                '%ndr%',
                '%destination hub%',
                '%reached destination%',
                '%exception%',
            ],
            'delivered' => ['%delivered%'],
            'rto' => ['%rto%', '%return to origin%', '%return initiated%', '%return delivered%', '%return in transit%'],
            default => [],
        };
    }
}
