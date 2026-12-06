<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One free-form notepad per student per lesson item. Tenant scope flows
 * through the item's lesson chain — this table is user-scoped only.
 */
class LessonItemNote extends Model
{
    use HasFactory;

    protected $fillable = [
        'user_id',
        'lesson_item_id',
        'body',
    ];

    public function item(): BelongsTo
    {
        return $this->belongsTo(LessonItem::class, 'lesson_item_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
