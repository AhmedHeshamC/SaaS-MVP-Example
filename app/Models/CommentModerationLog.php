<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CommentModerationLog extends Model
{
    use HasFactory, HasUuids;

    protected $fillable = [
        'comment_id',
        'action',
        'performed_by',
        'previous_content',
        'reason',
    ];

    protected function casts(): array
    {
        return [
            'action' => 'string', // enum: 'edited', 'deleted', 'restored'
        ];
    }

    public function comment(): BelongsTo
    {
        return $this->belongsTo(Comment::class);
    }

    public function performedBy(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
