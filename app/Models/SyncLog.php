<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class SyncLog extends Model
{
    use HasFactory, HasUuids;

    protected $fillable = [
        'api_source_id',
        'status',
        'records_total',
        'records_processed',
        'records_created',
        'records_updated',
        'records_skipped',
        'records_failed',
        'errors',
        'started_at',
        'completed_at',
        'triggered_by',
        'triggered_by_user_id',
        'metadata',
    ];

    protected $hidden = [
        'errors',      // May contain sensitive API error details
        'metadata',    // May contain internal URLs or IPs
    ];

    protected $casts = [
        'status' => 'string', // enum: 'success', 'partial', 'failed', 'cancelled'
        'records_total' => 'integer',
        'records_processed' => 'integer',
        'records_created' => 'integer',
        'records_updated' => 'integer',
        'records_skipped' => 'integer',
        'records_failed' => 'integer',
        'errors' => 'array',
        'started_at' => 'datetime',
        'completed_at' => 'datetime',
        'metadata' => 'array',
    ];

    public function apiSource(): BelongsTo
    {
        return $this->belongsTo(ApiSource::class);
    }

    public function triggeredByUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'triggered_by_user_id');
    }

    public function syncConflicts(): HasMany
    {
        return $this->hasMany(SyncConflict::class);
    }

    public function scopeRecent($query)
    {
        return $query->orderBy('created_at', 'desc');
    }

    public function scopeByStatus($query, $status)
    {
        return $query->where('status', $status);
    }

    public function scopePending($query)
    {
        return $query->where('status', 'running');
    }

    public function scopeFailed($query)
    {
        return $query->whereIn('status', ['failed', 'partial']);
    }
}
