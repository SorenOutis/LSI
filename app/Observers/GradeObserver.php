<?php

namespace App\Observers;

use App\Models\Grade;
use App\Models\Section;
use App\Services\GradingSheets\CollegeFfgSyncService;
use Throwable;

class GradeObserver
{
    public function saved(Grade $grade): void
    {
        $this->syncFfg($grade);
    }

    public function deleted(Grade $grade): void
    {
        $this->syncFfg($grade);
    }

    private function syncFfg(Grade $grade): void
    {
        if (
            ! $grade->section_id
            || ! $grade->user_id
            || $grade->period === Section::COLLEGE_PERIOD_FFG
            || ! array_key_exists((string) $grade->period, Section::COLLEGE_FFG_WEIGHTS)
        ) {
            return;
        }

        try {
            app(CollegeFfgSyncService::class)->syncForStudent(
                (int) $grade->user_id,
                (int) $grade->section_id,
                $grade->recorded_by ? (int) $grade->recorded_by : null,
            );
        } catch (Throwable) {
            // Never block period grade writes if FFG sync fails unexpectedly.
        }
    }
}
