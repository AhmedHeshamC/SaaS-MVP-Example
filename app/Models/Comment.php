<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Comment extends Model
{
    use HasFactory, HasUuids;

    protected $fillable = [
        'content',
        'conference_id',
        'user_id',
        'parent_id',
        'edited_at',
        'edit_count',
        'is_deleted',
        'deleted_at',
        'deleted_by',
        'deletion_reason',
    ];

    protected function casts(): array
    {
        return [
            'edited_at' => 'datetime',
            'deleted_at' => 'datetime',
            'is_deleted' => 'boolean',
            'edit_count' => 'integer',
        ];
    }

    public function conference(): BelongsTo
    {
        return $this->belongsTo(Conference::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function parent(): BelongsTo
    {
        return $this->belongsTo(Comment::class, 'parent_id');
    }

    public function replies(): HasMany
    {
        return $this->hasMany(Comment::class, 'parent_id');
    }

    public function deletedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'deleted_by');
    }

    public function moderationLogs(): HasMany
    {
        return $this->hasMany(CommentModerationLog::class);
    }

    public function scopeActive($query)
    {
        return $query->where('is_deleted', false);
    }

    public function scopeForConference($query, $conferenceId)
    {
        return $query->where('conference_id', $conferenceId);
    }

    public function canBeEditedBy(User $user): bool
    {
        // Owner can edit within 24 hours
        if ($this->user_id === $user->id) {
            return $this->created_at->diffInHours(now()) < 24;
        }

        return false;
    }

    public function canBeDeletedBy(User $user): bool
    {
        // Owner can always delete their own comment
        if ($this->user_id === $user->id) {
            return true;
        }

        // Admin can delete any comment
        return $user->isAdmin();
    }

    public function canBeModeratedBy(User $user): bool
    {
        return $user->isAdmin();
    }
}
