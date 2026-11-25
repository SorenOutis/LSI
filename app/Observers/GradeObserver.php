<?php

namespace App\Observers;

use App\Models\Grade;
use App\Models\Section;
use App\Services\GradingSheets\CollegeFfgSyncService;
use App\Services\GradingSheets\ShsSemestralSyncService;
use Throwable;

class GradeObserver
{
    public function saved(Grade $grade): void
    {
        $this->syncDerivedGrades($grade);
    }

    public function deleted(Grade $grade): void
    {
        $this->syncDerivedGrades($grade);
    }

    private function syncDerivedGrades(Grade $grade): void
    {
        if (
            ! $grade->section_id
            || ! $grade->user_id
            || $grade->period === Section::COLLEGE_PERIOD_FFG
            || Section::isSeniorHighFinalPeriod((string) $grade->period)
        ) {
            return;
        }

        $recordedBy = $grade->recorded_by ? (int) $grade->recorded_by : null;

        try {
            if (array_key_exists((string) $grade->period, Section::COLLEGE_FFG_WEIGHTS)) {
                app(CollegeFfgSyncService::class)->syncForStudent(
                    (int) $grade->user_id,
                    (int) $grade->section_id,
                    $recordedBy,
                );

                return;
            }

            $semesterKey = Section::seniorHighSemesterKeyForQuarterPeriod((string) $grade->period);
            if ($semesterKey !== null) {
                app(ShsSemestralSyncService::class)->syncForStudent(
                    (int) $grade->user_id,
                    (int) $grade->section_id,
                    $semesterKey,
                    $recordedBy,
                );
            }
        } catch (Throwable) {
            // Never block period grade writes if derived final grade sync fails unexpectedly.
        }
    }
}
