<?php

namespace App\Services\GradingSheets;

use App\Models\Grade;
use App\Models\Section;

class CollegeFfgSyncService
{
    /**
     * Recompute and persist (or clear if incomplete) a College student's FFG row in `grades`.
     */
    public function syncForStudent(int $userId, int $sectionId, ?int $recordedBy = null): ?Grade
    {
        if ($userId <= 0 || $sectionId <= 0) {
            return null;
        }

        $section = Section::withoutGlobalScope('workspace')->find($sectionId);
        if (! $section || $section->school_level !== Section::SCHOOL_LEVEL_COLLEGE) {
            return null;
        }

        $periodGrades = Grade::withoutGlobalScope('workspace')
            ->where('user_id', $userId)
            ->where('section_id', $sectionId)
            ->whereIn('period', array_keys(Section::COLLEGE_FFG_WEIGHTS))
            ->get()
            ->keyBy('period');

        $percentageFor = static function (?Grade $grade): ?float {
            if (! $grade) {
                return null;
            }

            if ((float) $grade->max_score > 0) {
                return round(((float) $grade->score / (float) $grade->max_score) * 100, 2);
            }

            return (float) $grade->score;
        };

        $settings = is_array($section->ffg_settings) ? $section->ffg_settings : [];
        $overrides = is_array($settings['remark_overrides'] ?? null) ? $settings['remark_overrides'] : [];
        $rawOverride = $overrides["u:{$userId}"] ?? null;
        $remarkOverride = is_string($rawOverride) && in_array(strtoupper(trim($rawOverride)), Section::COLLEGE_FFG_SPECIAL_REMARKS, true)
            ? strtoupper(trim($rawOverride))
            : null;

        $calc = GradingFormulaEngine::computeCollegeFfg(
            $percentageFor($periodGrades->get('Prelim')),
            $percentageFor($periodGrades->get('Midterm')),
            $percentageFor($periodGrades->get('Final')),
            $remarkOverride,
        );

        if ($remarkOverride === null && (! $calc['is_complete'] || $calc['ffg'] === null)) {
            Grade::withoutGlobalScope('workspace')
                ->where('user_id', $userId)
                ->where('section_id', $sectionId)
                ->where('period', Section::COLLEGE_PERIOD_FFG)
                ->delete();

            return null;
        }

        $existingFfg = Grade::withoutGlobalScope('workspace')
            ->where('user_id', $userId)
            ->where('section_id', $sectionId)
            ->where('period', Section::COLLEGE_PERIOD_FFG)
            ->first();

        $resolvedRecorder = $recordedBy
            ?? $periodGrades->get('Final')?->recorded_by
            ?? $periodGrades->get('Midterm')?->recorded_by
            ?? $periodGrades->get('Prelim')?->recorded_by
            ?? $existingFfg?->recorded_by;

        return Grade::withoutGlobalScope('workspace')->updateOrCreate(
            [
                'user_id' => $userId,
                'section_id' => $sectionId,
                'period' => Section::COLLEGE_PERIOD_FFG,
            ],
            [
                'workspace_id' => $section->workspace_id,
                'subject' => $section->name,
                'score' => $calc['ffg'] ?? 0,
                'max_score' => 100,
                'remarks' => $calc['remarks'],
                'recorded_by' => $resolvedRecorder,
            ],
        );
    }

    /**
     * Sync persisted FFG rows for every student that has period grades in a College section.
     */
    public function syncForSection(Section $section, ?int $recordedBy = null): int
    {
        if ($section->school_level !== Section::SCHOOL_LEVEL_COLLEGE) {
            return 0;
        }

        $userIds = Grade::withoutGlobalScope('workspace')
            ->where('section_id', $section->id)
            ->whereIn('period', array_keys(Section::COLLEGE_FFG_WEIGHTS))
            ->distinct()
            ->pluck('user_id');

        $synced = 0;

        foreach ($userIds as $userId) {
            $grade = $this->syncForStudent((int) $userId, (int) $section->id, $recordedBy);
            if ($grade) {
                $synced++;
            }
        }

        return $synced;
    }
}
