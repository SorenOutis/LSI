<?php

namespace App\Models;

use App\Models\Concerns\BelongsToWorkspace;
use Database\Factories\StudyDeckCategoryFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class StudyDeckCategory extends Model
{
    /** @use HasFactory<StudyDeckCategoryFactory> */
    use BelongsToWorkspace, HasFactory;

    protected $fillable = [
        'name',
        'slug',
        'description',
        'sort_order',
        'workspace_id',
        'admin_id',
    ];

    protected function casts(): array
    {
        return [
            'sort_order' => 'integer',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (self $model): void {
            if (blank($model->slug) && filled($model->name)) {
                $model->slug = Str::slug($model->name);
            }
        });

        static::updating(function (self $model): void {
            if ($model->isDirty('name') && blank($model->slug)) {
                $model->slug = Str::slug($model->name);
            }
        });
    }

    public function decks(): HasMany
    {
        return $this->hasMany(StudyDeck::class);
    }
}
