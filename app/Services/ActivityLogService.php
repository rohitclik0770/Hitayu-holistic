<?php

namespace App\Services;

use App\Models\ActivityLog;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Schema;
use Throwable;

class ActivityLogService
{
    /**
     * @param  array<string, mixed>  $properties
     */
    public function record(
        string $event,
        ?Model $subject = null,
        ?string $description = null,
        array $properties = [],
        ?int $causerId = null
    ): ?ActivityLog {
        if (! Schema::hasTable('activity_logs')) {
            return null;
        }

        try {
            $subject_key = $subject?->getKey();
            $user_id = $causerId ?? $this->currentUserId();

            return ActivityLog::create([
                'subject_type' => $subject?->getMorphClass(),
                'subject_id' => $subject_key,
                'user_id' => $user_id,
                'causer_id' => $user_id,
                'module' => $subject ? class_basename($subject) : data_get($properties, 'module'),
                'record_id' => is_numeric($subject_key) ? (int) $subject_key : null,
                'action' => $event,
                'event' => $event,
                'description' => $description,
                'old_data' => data_get($properties, 'old_data'),
                'new_data' => data_get($properties, 'new_data'),
                'ip_address' => request()->ip(),
                'properties' => $properties,
            ]);
        } catch (Throwable) {
            return null;
        }
    }

    private function currentUserId(): ?int
    {
        $id = auth()->id();

        return is_int($id) ? $id : null;
    }
}
