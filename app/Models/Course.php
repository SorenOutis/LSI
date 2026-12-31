<?php

namespace App\Models;

use App\Models\Concerns\BelongsToWorkspace;
use App\Models\Concerns\HasPublicUuid;
use App\Support\PublicFileUrl;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class Course extends Model
{
    use BelongsToWorkspace, HasFactory, HasPublicUuid;

    public const CERTIFICATE_ENABLED = 'enabled';

    public const CERTIFICATE_COMING_SOON = 'coming_soon';

    public const CERTIFICATE_DISABLED = 'disabled';

    protected $fillable = [
        'uuid',
        'name',
        'description',
        'total_lessons',
        'is_published',
        'is_global',
        'enforce_sequence',
        'certificate_status',
        'cover_photo',
        'certificate_template_image',
        'certificate_signature_image',
        'certificate_signatory_name',
        'certificate_signatory_title',
        'certificate_config',
        'learner_badge_name',
        'learner_badge_description',
        'learner_badge_image',
        'workspace_id',
        'admin_id',
    ];

    protected $casts = [
        'total_lessons' => 'integer',
        'is_published' => 'boolean',
        'is_global' => 'boolean',
        'enforce_sequence' => 'boolean',
        'certificate_config' => 'array',
    ];

    /**
     * Get the cover photo URL.
     */
    public function getCoverPhotoUrlAttribute(): ?string
    {
        return PublicFileUrl::resolve($this->cover_photo);
    }

    /**
     * Get the uploaded certificate template image URL.
     */
    public function getCertificateTemplateImageUrlAttribute(): ?string
    {
        return PublicFileUrl::resolve($this->certificate_template_image);
    }

    /**
     * Get the uploaded course learner badge image URL.
     */
    public function getLearnerBadgeImageUrlAttribute(): ?string
    {
        return PublicFileUrl::resolve($this->learner_badge_image);
    }

    /**
     * Normalized certificate availability state: enabled, coming_soon, or disabled.
     */
    public function certificateStatus(): string
    {
        $status = (string) ($this->certificate_status ?? self::CERTIFICATE_ENABLED);

        return in_array($status, [self::CERTIFICATE_ENABLED, self::CERTIFICATE_COMING_SOON, self::CERTIFICATE_DISABLED], true)
            ? $status
            : self::CERTIFICATE_ENABLED;
    }

    public function certificatesEnabled(): bool
    {
        return $this->certificateStatus() === self::CERTIFICATE_ENABLED;
    }

    public function certificatesComingSoon(): bool
    {
        return $this->certificateStatus() === self::CERTIFICATE_COMING_SOON;
    }

    /**
     * Whether students must complete lessons in sequence before unlocking later topics.
     */
    public function enforcesSequence(): bool
    {
        return (bool) ($this->enforce_sequence ?? true);
    }

    /**
     * Default certificate text/signature/QR overlay configuration.
     *
     * @return array{name_x: int, name_y: int, name_color: string, name_size: string, title_x: int, title_y: int, title_color: string, title_size: string, show_date: bool, date_x: int, date_y: int, signature_x: int, signature_y: int, show_qr: bool, qr_x: int, qr_y: int, qr_size: int, show_code: bool, show_verify: bool, code_size: string, code_x: int, code_y: int, verify_x: int, verify_y: int}
     */
    public static function defaultCertificateConfig(): array
    {
        return [
            'name_x' => 50,
            'name_y' => 48,
            'name_color' => '#252A2E',
            'name_size' => 'md',
            'title_x' => 50,
            'title_y' => 66,
            'title_color' => '#252A2E',
            'title_size' => 'md',
            'show_date' => true,
            'date_x' => 35,
            'date_y' => 79,
            'signature_x' => 34,
            'signature_y' => 84,
            'show_qr' => true,
            'qr_x' => 50,
            'qr_y' => 81,
            'qr_size' => 9,
            'show_code' => true,
            'show_verify' => false,
            'code_size' => 'md',
            'code_x' => 65,
            'code_y' => 79,
            'verify_x' => 84,
            'verify_y' => 84,
        ];
    }

    /**
     * Normalized overlay settings for placing the student's account name,
     * completion date, authorized signature, and verification QR code on the
     * certificate template.
     *
     * @return array{name_x: int, name_y: int, name_color: string, name_size: string, title_x: int, title_y: int, title_color: string, title_size: string, show_date: bool, date_x: int, date_y: int, signature_x: int, signature_y: int, show_qr: bool, qr_x: int, qr_y: int, qr_size: int, show_code: bool, show_verify: bool, code_size: string, code_x: int, code_y: int, verify_x: int, verify_y: int}
     */
    public function normalizedCertificateConfig(): array
    {
        $defaults = self::defaultCertificateConfig();
        $config = is_array($this->certificate_config) ? $this->certificate_config : [];
        $size = $this->normalizeSizePreset($config['name_size'] ?? $defaults['name_size']);
        $titleSize = $this->normalizeSizePreset($config['title_size'] ?? $defaults['title_size']);
        $codeSize = $this->normalizeSizePreset($config['code_size'] ?? $defaults['code_size']);

        return [
            'name_x' => max(10, min(90, (int) ($config['name_x'] ?? $defaults['name_x']))),
            'name_y' => max(10, min(90, (int) ($config['name_y'] ?? $defaults['name_y']))),
            'name_color' => is_string($config['name_color'] ?? null) && trim($config['name_color']) !== ''
                ? trim($config['name_color'])
                : $defaults['name_color'],
            'name_size' => $size,
            'title_x' => max(10, min(90, (int) ($config['title_x'] ?? $defaults['title_x']))),
            'title_y' => max(10, min(90, (int) ($config['title_y'] ?? $defaults['title_y']))),
            'title_color' => is_string($config['title_color'] ?? null) && trim($config['title_color']) !== ''
                ? trim($config['title_color'])
                : $defaults['title_color'],
            'title_size' => $titleSize,
            'show_date' => (bool) ($config['show_date'] ?? $defaults['show_date']),
            'date_x' => max(10, min(90, (int) ($config['date_x'] ?? $defaults['date_x']))),
            'date_y' => max(15, min(95, (int) ($config['date_y'] ?? $defaults['date_y']))),
            'signature_x' => max(10, min(90, (int) ($config['signature_x'] ?? $defaults['signature_x']))),
            'signature_y' => max(15, min(95, (int) ($config['signature_y'] ?? $defaults['signature_y']))),
            'show_qr' => (bool) ($config['show_qr'] ?? $defaults['show_qr']),
            'qr_x' => max(10, min(90, (int) ($config['qr_x'] ?? $defaults['qr_x']))),
            'qr_y' => max(15, min(95, (int) ($config['qr_y'] ?? $defaults['qr_y']))),
            'qr_size' => max(6, min(28, (int) ($config['qr_size'] ?? $defaults['qr_size']))),
            'show_code' => (bool) ($config['show_code'] ?? $defaults['show_code']),
            'show_verify' => (bool) ($config['show_verify'] ?? $defaults['show_verify']),
            'code_size' => $codeSize,
            'code_x' => max(10, min(90, (int) ($config['code_x'] ?? $defaults['code_x']))),
            'code_y' => max(15, min(95, (int) ($config['code_y'] ?? $defaults['code_y']))),
            'verify_x' => max(10, min(90, (int) ($config['verify_x'] ?? $defaults['verify_x']))),
            'verify_y' => max(15, min(95, (int) ($config['verify_y'] ?? $defaults['verify_y']))),
        ];
    }

    /**
     * Keep a text size preset on one of the supported steps.
     */
    private function normalizeSizePreset(mixed $value): string
    {
        $size = (string) $value;

        return in_array($size, ['sm', 'md', 'lg', 'xl'], true) ? $size : 'md';
    }

    public function certificates()
    {
        return $this->hasMany(CourseCertificate::class);
    }

    /**
     * The users (students) enrolled in this course.
     */
    public function users()
    {
        return $this->belongsToMany(User::class)
            ->using(CourseUser::class)
            ->withPivot('completed_lessons', 'xp_earned', 'next_deadline')
            ->withTimestamps();
    }

    /**
     * Sections explicitly allowed to see this course. Empty means open to
     * everyone in the workspace (subject to direct enrollment or published decks).
     */
    public function sections(): BelongsToMany
    {
        return $this->belongsToMany(Section::class, 'course_section')->withTimestamps();
    }

    /**
     * Whether a student may open this course. Direct enrollment counts; when
     * sections are assigned to the course, only students in those sections (or
     * directly enrolled) can see it. Otherwise, any published source deck
     * visible within the course's workspace grants access.
     */
    public function isVisibleTo(User $user): bool
    {
        if ($user->is_admin) {
            return true;
        }

        if ($this->is_published === false) {
            return false;
        }

        if ($this->users()->whereKey($user->id)->exists()) {
            return true;
        }

        if (CourseCertificate::withoutGlobalScope('workspace')
            ->where('user_id', $user->id)
            ->where('course_id', $this->id)
            ->exists()) {
            return true;
        }

        if (LessonUserProgress::query()
            ->where('user_id', $user->id)
            ->whereHas('lesson.module', fn ($query) => $query->where('course_id', $this->id))
            ->exists()) {
            return true;
        }

        $sectionIds = $user->sections()->pluck('sections.id')->all();

        $assignedSectionIds = $this->sections()->pluck('sections.id')->all();

        if ($assignedSectionIds !== []) {
            return count(array_intersect($sectionIds, $assignedSectionIds)) > 0;
        }

        return StudyDeck::query()
            ->where('study_decks.workspace_id', $this->workspace_id)
            ->published()
            ->whereHas('sourceLesson.module', fn ($query) => $query->where('course_id', $this->id))
            ->visibleToSections($sectionIds)
            ->exists();
    }

    /**
     * The modules in this course.
     */
    public function modules()
    {
        return $this->hasMany(CourseModule::class)->orderBy('sort_order');
    }

    /**
     * Get completed lesson count for a specific user.
     */
    public function completedLessonsForUser(User $user): int
    {
        $lessonIds = $this->modules()
            ->with('lessons')
            ->get()
            ->pluck('lessons.*.id')
            ->flatten();

        return LessonUserProgress::where('user_id', $user->id)
            ->whereIn('lesson_id', $lessonIds)
            ->where('completed', true)
            ->count();
    }

    /**
     * Get total lessons count across all modules.
     */
    public function getTotalLessonsCountAttribute(): int
    {
        return $this->modules()
            ->withCount('lessons')
            ->get()
            ->sum('lessons_count');
    }
}
