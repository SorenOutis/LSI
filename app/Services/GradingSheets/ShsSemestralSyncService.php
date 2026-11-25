<?php

namespace App\Services\GradingSheets;

use App\Models\Grade;
use App\Models\Section;

class ShsSemestralSyncService
{
    /**
     * Recompute and persist (or clear if incomplete) an SHS student's Final Semestral Grade row in `grades`.
     */
    public function syncForStudent(int $userId, int $sectionId, string $semesterKey, ?int $recordedBy = null): ?Grade
    {
        if ($userId <= 0 || $sectionId <= 0) {
            return null;
        }

        $section = Section::withoutGlobalScope('workspace')->find($sectionId);
        if (! $section || $section->school_level !== Section::SCHOOL_LEVEL_SENIOR_HIGH) {
            return null;
        }

        $semesterSpec = collect(Section::seniorHighGradeSemesters())
            ->firstWhere('key', $semesterKey);

        if (! is_array($semesterSpec) || count($semesterSpec['quarters'] ?? []) < 2) {
            return null;
        }

        $q1Key = (string) $semesterSpec['quarters'][0]['key'];
        $q2Key = (string) $semesterSpec['quarters'][1]['key'];
        $finalPeriod = Section::seniorHighFinalPeriodForSemester($semesterKey);

        $quarterGrades = Grade::withoutGlobalScope('workspace')
            ->where('user_id', $userId)
            ->where('section_id', $sectionId)
            ->whereIn('period', [$q1Key, $q2Key])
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

        $calc = GradingFormulaEngine::computeShsSemestralGrade(
            $percentageFor($quarterGrades->get($q1Key)),
            $percentageFor($quarterGrades->get($q2Key)),
        );

        if (! $calc['is_complete'] || $calc['final_grade'] === null) {
            Grade::withoutGlobalScope('workspace')
                ->where('user_id', $userId)
                ->where('section_id', $sectionId)
                ->where('period', $finalPeriod)
                ->delete();

            return null;
        }

        $existingFinal = Grade::withoutGlobalScope('workspace')
            ->where('user_id', $userId)
            ->where('section_id', $sectionId)
            ->where('period', $finalPeriod)
            ->first();

        $resolvedRecorder = $recordedBy
            ?? $quarterGrades->get($q2Key)?->recorded_by
            ?? $quarterGrades->get($q1Key)?->recorded_by
            ?? $existingFinal?->recorded_by;

        return Grade::withoutGlobalScope('workspace')->updateOrCreate(
            [
                'user_id' => $userId,
                'section_id' => $sectionId,
                'period' => $finalPeriod,
            ],
            [
                'workspace_id' => $section->workspace_id,
                'subject' => $section->name,
                'score' => $calc['final_grade'],
                'max_score' => 100,
                'remarks' => $calc['remarks'],
                'recorded_by' => $resolvedRecorder,
            ],
        );
    }

    /**
     * Sync persisted Final Semestral Grade rows for every student in an SHS section for one semester.
     */
    public function syncForSection(Section $section, string $semesterKey, ?int $recordedBy = null): int
    {
        if ($section->school_level !== Section::SCHOOL_LEVEL_SENIOR_HIGH) {
            return 0;
        }

        $semesterSpec = collect(Section::seniorHighGradeSemesters())
            ->firstWhere('key', $semesterKey);

        if (! is_array($semesterSpec) || count($semesterSpec['quarters'] ?? []) < 2) {
            return 0;
        }

        $quarterKeys = [
            (string) $semesterSpec['quarters'][0]['key'],
            (string) $semesterSpec['quarters'][1]['key'],
        ];

        $userIds = Grade::withoutGlobalScope('workspace')
            ->where('section_id', $section->id)
            ->whereIn('period', $quarterKeys)
            ->distinct()
            ->pluck('user_id');

        $synced = 0;

        foreach ($userIds as $userId) {
            $grade = $this->syncForStudent((int) $userId, (int) $section->id, $semesterKey, $recordedBy);
            if ($grade) {
                $synced++;
            }
        }

        return $synced;
    }
}
