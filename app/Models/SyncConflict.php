<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SyncConflict extends Model
{
    use HasFactory, HasUuids;

    protected $fillable = [
        'sync_log_id',
        'external_id',
        'external_data',
        'existing_conference_id',
        'conflict_type',
        'resolution',
        'resolution_notes',
        'resolved_by',
        'resolved_at',
    ];

    protected $casts = [
        'external_data' => 'array',
        'resolution' => 'string', // enum: 'pending', 'created', 'updated', 'skipped', 'failed'
        'resolved_at' => 'datetime',
    ];

    public function syncLog(): BelongsTo
    {
        return $this->belongsTo(SyncLog::class);
    }

    public function existingConference(): BelongsTo
    {
        return $this->belongsTo(Conference::class, 'existing_conference_id');
    }

    public function resolvedBy(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function scopePending($query)
    {
        return $query->where('resolution', 'pending');
    }

    public function scopeByType($query, $type)
    {
        return $query->where('conflict_type', $type);
    }

    public function isResolved(): bool
    {
        return $this->resolution !== 'pending';
    }
}
