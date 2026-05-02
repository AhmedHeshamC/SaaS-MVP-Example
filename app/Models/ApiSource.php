<?php

namespace App\Models;

use App\Casts\EncryptedJsonCast;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class ApiSource extends Model
{
    use HasFactory, HasUuids, SoftDeletes;

    protected $fillable = [
        'name',
        'base_url',
        'auth_type',
        'auth_credentials',
        'mapping_config',
        'sync_frequency',
        'sync_cron',
        'sync_timezone',
        'last_sync_at',
        'last_sync_status',
        'is_active',
        'created_by',
    ];

    protected $casts = [
        'auth_credentials' => EncryptedJsonCast::class,
        'mapping_config' => 'array',
        'is_active' => 'boolean',
        'last_sync_at' => 'datetime',
    ];

    protected $hidden = [
        'auth_credentials',
    ];

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function syncLogs(): HasMany
    {
        return $this->hasMany(SyncLog::class);
    }

    public function conferences(): HasMany
    {
        return $this->hasMany(Conference::class, 'source_api_id');
    }

    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    public function scopeByUser($query, $userId)
    {
        return $query->where('created_by', $userId);
    }

    public function canBeManagedBy(User $user): bool
    {
        return $user->isAdmin();
    }
}
