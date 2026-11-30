<?php

namespace App\Models;

use App\Models\Concerns\BelongsToWorkspace;
use Database\Factories\StudyDailyAwardFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StudyDailyAward extends Model
{
    /** @use HasFactory<StudyDailyAwardFactory> */
    use BelongsToWorkspace, HasFactory;

    protected $fillable = [
        'workspace_id',
        'user_id',
        'awarded_on',
        'cards_reviewed',
        'xp_awarded',
        'practice_completed',
        'practice_xp',
    ];

    protected function casts(): array
    {
        return [
            'awarded_on' => 'immutable_date',
            'cards_reviewed' => 'integer',
            'xp_awarded' => 'integer',
            'practice_completed' => 'integer',
            'practice_xp' => 'integer',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
