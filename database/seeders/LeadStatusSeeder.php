<?php

namespace Database\Seeders;

use App\Models\Lead;
use App\Models\StatusMaster;
use Illuminate\Database\Seeder;

class LeadStatusSeeder extends Seeder
{
    public function run(): void
    {
        foreach ($this->statuses() as $sortOrder => [$code, $label, $color]) {
            StatusMaster::updateOrCreate(
                ['module' => 'lead', 'code' => $code],
                [
                    'label' => $label,
                    'sort_order' => $sortOrder + 1,
                    'color' => $color,
                    'is_system' => true,
                    'is_active' => true,
                ],
            );
        }
    }

    /**
     * @return list<array{string, string, string}>
     */
    private function statuses(): array
    {
        return [
            ['new', Lead::STATUSES['new'], 'primary'],
            ['assigned', Lead::STATUSES['assigned'], 'info'],
            ['follow_up', Lead::STATUSES['follow_up'], 'warning'],
            ['payment_pending', Lead::STATUSES['payment_pending'], 'warning'],
            ['partial_paid', Lead::STATUSES['partial_paid'], 'info'],
            ['converted', Lead::STATUSES['converted'], 'success'],
            ['rejected', Lead::STATUSES['rejected'], 'danger'],
            ['cancelled', Lead::STATUSES['cancelled'], 'danger'],
        ];
    }
}
