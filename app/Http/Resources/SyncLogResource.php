<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class SyncLogResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'api_source_id' => $this->api_source_id,
            'status' => $this->status,
            'records_total' => $this->records_total,
            'records_processed' => $this->records_processed,
            'records_created' => $this->records_created,
            'records_updated' => $this->records_updated,
            'records_skipped' => $this->records_skipped,
            'records_failed' => $this->records_failed,
            'errors' => $this->errors,
            'started_at' => $this->started_at?->toIso8601String(),
            'completed_at' => $this->completed_at?->toIso8601String(),
            'triggered_by' => $this->triggered_by,
            'triggered_by_user_id' => $this->triggered_by_user_id,
            'duration_seconds' => $this->completed_at && $this->started_at
                ? $this->started_at->diffInSeconds($this->completed_at)
                : null,
            'created_at' => $this->created_at->toIso8601String(),
        ];
    }
}
