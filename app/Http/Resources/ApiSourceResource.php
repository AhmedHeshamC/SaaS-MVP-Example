<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ApiSourceResource extends JsonResource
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
            'name' => $this->name,
            'base_url' => $this->base_url,
            'auth_type' => $this->auth_type,
            // Never expose auth_credentials in API responses
            'mapping_config' => $this->mapping_config,
            'sync_frequency' => $this->sync_frequency,
            'sync_timezone' => $this->sync_timezone,
            'last_sync_at' => $this->last_sync_at?->toIso8601String(),
            'last_sync_status' => $this->last_sync_status,
            'is_active' => $this->is_active,
            'created_by' => $this->creator?->id,
            'created_at' => $this->created_at->toIso8601String(),
            'updated_at' => $this->updated_at->toIso8601String(),
        ];
    }
}
