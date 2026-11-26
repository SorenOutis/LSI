<?php

namespace App\Models;

use App\Models\Concerns\BelongsToWorkspace;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

class Section extends Model
{
    use BelongsToWorkspace, HasFactory;

    protected $fillable = [
        'name',
        'season_id',
        'school_level',
        'join_code',
        'workspace_id',
        'admin_id',
        'leaderboard_enabled',
        'activity_record_enabled',
        'activity_record_terms',
        'ffg_settings',
    ];

    public const SCHOOL_LEVEL_COLLEGE = 'college';

    public const SCHOOL_LEVEL_SENIOR_HIGH = 'senior_high';

    public const COLLEGE_PERIOD_FFG = 'FFG';

    public const COLLEGE_FFG_OUTSTANDING_GRADE = 85;

    public const COLLEGE_FFG_PASSING_GRADE = 75;

    /** @var list<string> */
    public const COLLEGE_FFG_SPECIAL_REMARKS = ['DROPPED', 'INC', 'NFE'];

    public const DEFAULT_FFG_CERTIFICATION = 'I hereby certify that the above grades are accurate and were computed solely based on the examinations, quizzes and/ or other requirements submitted by the students.';

    /**
     * Canonical College Final Final Grade (FFG) weights across the 3 term sheets.
     *
     * @var array<string, float>
     */
    public const COLLEGE_FFG_WEIGHTS = [
        'Prelim' => 0.30,
        'Midterm' => 0.30,
        'Final' => 0.40,
    ];

    public const SHS_FIRST_SEMESTER_FINAL = 'First Semester - Final Semestral Grade';

    public const SHS_SECOND_SEMESTER_FINAL = 'Second Semester - Final Semestral Grade';

    public const SHS_PASSING_GRADE = 75;

    protected $hidden = [
        'password',
    ];

    protected function casts(): array
    {
        return [
            'password' => 'hashed',
            'leaderboard_enabled' => 'boolean',
            'activity_record_enabled' => 'boolean',
            'activity_record_terms' => 'array',
            'ffg_settings' => 'array',
        ];
    }

    /**
     * Generate a unique 8-character join code (format: XXXXXXXX).
     * Uses uppercase alphanumeric characters, excluding ambiguous ones (O,0,I,1).
     *
     * Join codes must be globally unique across ALL admins' sections,
     * so we bypass the workspace global scope here.
     */
    public static function generateUniqueJoinCode(): string
    {
        $characters = 'ABCDEFGHJKMNPQRSTUVWXYZ23456789';
        $maxAttempts = 100;
        $attempts = 0;

        do {
            $code = '';
            for ($i = 0; $i < 8; $i++) {
                $code .= $characters[random_int(0, strlen($characters) - 1)];
            }
            $attempts++;
        } while (static::withoutGlobalScope('workspace')->where('join_code', $code)->exists() && $attempts < $maxAttempts);

        return $code;
    }

    /**
     * Format a join code with a hyphen in the middle for display (e.g., 9H84K6B5 → 9H84-K6B5).
     */
    public static function formatJoinCode(string $code): string
    {
        return substr($code, 0, 4).'-'.substr($code, 4);
    }

    /**
     * Normalize a join code by removing hyphens and uppercasing.
     */
    public static function normalizeJoinCode(string $code): string
    {
        return Str::upper(str_replace('-', '', $code));
    }

    /**
     * Find a section by join code across ALL workspaces.
     * Join codes are globally unique, so we bypass the workspace scope here.
     */
    public static function findByJoinCode(string $code): ?self
    {
        return static::withoutGlobalScope('workspace')
            ->where('join_code', $code)
            ->first();
    }

    /**
     * Get the users associated with the section.
     */
    public function users()
    {
        return $this->belongsToMany(User::class)
            ->using(SectionUser::class)
            ->withPivot('season_id');
    }

    /**
     * Get the exams associated with the section.
     */
    public function exams()
    {
        return $this->hasMany(Exam::class);
    }

    public function progress()
    {
        return $this->hasMany(SectionProgress::class);
    }

    public function season()
    {
        return $this->belongsTo(Season::class);
    }

    public function grades()
    {
        return $this->hasMany(Grade::class);
    }

    public function gradePeriods(): array
    {
        if ($this->school_level === self::SCHOOL_LEVEL_SENIOR_HIGH) {
            return self::seniorHighGradePeriods();
        }

        return self::collegeGradePeriods();
    }

    public static function schoolLevelOptions(): array
    {
        return [
            self::SCHOOL_LEVEL_COLLEGE => 'College',
            self::SCHOOL_LEVEL_SENIOR_HIGH => 'Senior High School',
        ];
    }

    public static function collegeGradePeriods(): array
    {
        return [
            'Prelim' => 'Prelim',
            'Midterm' => 'Midterm',
            'Final' => 'Final',
        ];
    }

    public static function seniorHighGradePeriods(): array
    {
        return [
            'First Semester - 1st Quarter Grade' => 'First Semester - 1st Quarter Grade',
            'First Semester - 2nd Quarter Grade' => 'First Semester - 2nd Quarter Grade',
        ];
    }

    public static function seniorHighGradeSemesters(): array
    {
        return [
            [
                'key' => 'first_semester',
                'label' => 'First Semester',
                'quarters' => [
                    [
                        'key' => 'First Semester - 1st Quarter Grade',
                        'label' => '1st Quarter Grade',
                    ],
                    [
                        'key' => 'First Semester - 2nd Quarter Grade',
                        'label' => '2nd Quarter Grade',
                    ],
                ],
            ],
        ];
    }

    public static function seniorHighFinalPeriodForSemester(string $semesterKey): string
    {
        return $semesterKey === 'second_semester'
            ? self::SHS_SECOND_SEMESTER_FINAL
            : self::SHS_FIRST_SEMESTER_FINAL;
    }

    public static function isSeniorHighFinalPeriod(?string $period): bool
    {
        $trimmed = trim((string) $period);

        return $trimmed === self::SHS_FIRST_SEMESTER_FINAL
            || $trimmed === self::SHS_SECOND_SEMESTER_FINAL;
    }

    public static function seniorHighSemesterKeyForQuarterPeriod(?string $period): ?string
    {
        $trimmed = trim((string) $period);
        foreach (self::seniorHighGradeSemesters() as $semester) {
            foreach ($semester['quarters'] as $quarter) {
                if (strcasecmp($trimmed, $quarter['key']) === 0) {
                    return $semester['key'];
                }
            }
        }

        return null;
    }

    public static function examTermOptions(?string $schoolLevel = null): array
    {
        $shsOptions = [
            'First Semester - 1st Quarter' => 'First Semester - 1st Quarter',
            'First Semester - 2nd Quarter' => 'First Semester - 2nd Quarter',
        ];

        $collegeOptions = [
            'Prelim' => 'Prelim',
            'Midterm' => 'Midterm',
            'Final' => 'Final',
        ];

        if ($schoolLevel === self::SCHOOL_LEVEL_SENIOR_HIGH) {
            return $shsOptions;
        }

        if ($schoolLevel === self::SCHOOL_LEVEL_COLLEGE) {
            return $collegeOptions;
        }

        return [
            'Senior High School (Quarters)' => $shsOptions,
            'College (Periods)' => $collegeOptions,
        ];
    }

    public static function activityTermForPeriod(?string $period): string
    {
        $trimmed = trim((string) $period);
        if ($trimmed === '') {
            return '';
        }

        return trim((string) preg_replace('/\s+Grade$/i', '', $trimmed));
    }

    public static function normalizeTermKey(?string $term): string
    {
        return mb_strtolower(self::activityTermForPeriod($term));
    }

    public function isTermAllowedForActivityRecord(?string $term): bool
    {
        if (! $this->activity_record_enabled) {
            return false;
        }

        if (is_array($this->activity_record_terms)) {
            if (empty($this->activity_record_terms)) {
                return false;
            }

            if (empty($term)) {
                return true;
            }

            if (in_array($term, $this->activity_record_terms, true)) {
                return true;
            }

            foreach ($this->activity_record_terms as $allowed) {
                if (str_contains(strtolower($allowed), strtolower($term)) || str_contains(strtolower($term), strtolower($allowed))) {
                    return true;
                }
            }

            return false;
        }

        return true;
    }
}
