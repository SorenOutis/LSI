<?php

namespace App\Models;

use App\Models\Concerns\BelongsToWorkspace;
use Database\Factories\GradingSheetFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class GradingSheet extends Model
{
    /** @use HasFactory<GradingSheetFactory> */
    use BelongsToWorkspace, HasFactory;

    public const STATUS_DRAFT = 'draft';

    public const STATUS_PUBLISHED = 'published';

    protected $fillable = [
        'workspace_id',
        'admin_id',
        'section_id',
        'school_level',
        'term',
        'title',
        'source_filename',
        'source_path',
        'status',
        'formula_spec',
        'columns',
        'rows',
        'ai_summary',
        'publish_options',
        'published_at',
    ];

    protected function casts(): array
    {
        return [
            'formula_spec' => 'array',
            'columns' => 'array',
            'rows' => 'array',
            'publish_options' => 'array',
            'published_at' => 'datetime',
        ];
    }

    public function section(): BelongsTo
    {
        return $this->belongsTo(Section::class);
    }

    public function admin(): BelongsTo
    {
        return $this->belongsTo(User::class, 'admin_id');
    }

    public function isDraft(): bool
    {
        return $this->status === self::STATUS_DRAFT;
    }

    public function isPublished(): bool
    {
        return $this->status === self::STATUS_PUBLISHED;
    }

    public function matchedRowCount(): int
    {
        return collect($this->rows ?? [])
            ->filter(fn (array $row): bool => ! empty($row['user_id']))
            ->count();
    }

    public function unmatchedRowCount(): int
    {
        return collect($this->rows ?? [])
            ->filter(fn (array $row): bool => empty($row['user_id']))
            ->count();
    }
}
