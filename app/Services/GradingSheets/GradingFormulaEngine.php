<?php

namespace App\Services\GradingSheets;

use App\Models\Section;

class GradingFormulaEngine
{
    /**
     * Standard DepEd Senior High School transmutation table (initial grade lower bound => transmuted grade).
     *
     * @var list<array{min: float, grade: int}>
     */
    private const DEPED_TRANSMUTATION = [
        ['min' => 100.00, 'grade' => 100],
        ['min' => 98.40, 'grade' => 99],
        ['min' => 96.80, 'grade' => 98],
        ['min' => 95.20, 'grade' => 97],
        ['min' => 93.60, 'grade' => 96],
        ['min' => 92.00, 'grade' => 95],
        ['min' => 90.40, 'grade' => 94],
        ['min' => 88.80, 'grade' => 93],
        ['min' => 87.20, 'grade' => 92],
        ['min' => 85.60, 'grade' => 91],
        ['min' => 84.00, 'grade' => 90],
        ['min' => 82.40, 'grade' => 89],
        ['min' => 80.80, 'grade' => 88],
        ['min' => 79.20, 'grade' => 87],
        ['min' => 77.60, 'grade' => 86],
        ['min' => 76.00, 'grade' => 85],
        ['min' => 74.40, 'grade' => 84],
        ['min' => 72.80, 'grade' => 83],
        ['min' => 71.20, 'grade' => 82],
        ['min' => 69.60, 'grade' => 81],
        ['min' => 68.00, 'grade' => 80],
        ['min' => 66.40, 'grade' => 79],
        ['min' => 64.80, 'grade' => 78],
        ['min' => 63.20, 'grade' => 77],
        ['min' => 61.60, 'grade' => 76],
        ['min' => 60.00, 'grade' => 75],
        ['min' => 56.00, 'grade' => 74],
        ['min' => 52.00, 'grade' => 73],
        ['min' => 48.00, 'grade' => 72],
        ['min' => 44.00, 'grade' => 71],
        ['min' => 40.00, 'grade' => 70],
        ['min' => 36.00, 'grade' => 69],
        ['min' => 32.00, 'grade' => 68],
        ['min' => 28.00, 'grade' => 67],
        ['min' => 24.00, 'grade' => 66],
        ['min' => 20.00, 'grade' => 65],
        ['min' => 16.00, 'grade' => 64],
        ['min' => 12.00, 'grade' => 63],
        ['min' => 8.00, 'grade' => 62],
        ['min' => 4.00, 'grade' => 61],
        ['min' => 0.00, 'grade' => 60],
    ];

    /**
     * Official DepEd Senior High School subject tracks and their Written Work / Performance Task /
     * Quarterly Assessment weights (extracted from DepEd SHS E-Class Record Helper!AQ2:AW5).
     *
     * @var array<string, array{label: string, excel_label: string, ww: float, pt: float, qa: float}>
     */
    public const SHS_TRACKS = [
        'core_subject' => [
            'label' => 'Core Subject (All Tracks)',
            'excel_label' => 'Core Subject (All Tracks)',
            'ww' => 25.0,
            'pt' => 50.0,
            'qa' => 25.0,
        ],
        'academic_track' => [
            'label' => 'Academic Track (except Immersion)',
            'excel_label' => 'Academic Track (except Immersion)',
            'ww' => 25.0,
            'pt' => 45.0,
            'qa' => 30.0,
        ],
        'work_immersion' => [
            'label' => 'Work Immersion / Culminating Activity (Academic)',
            'excel_label' => 'Work Immersion/ Culminating Activity (for Academic Track)',
            'ww' => 35.0,
            'pt' => 40.0,
            'qa' => 25.0,
        ],
        'tvl_sports_arts' => [
            'label' => 'TVL / Sports / Arts and Design Track',
            'excel_label' => 'TVL/ Sports/ Arts and Design Track',
            'ww' => 20.0,
            'pt' => 60.0,
            'qa' => 20.0,
        ],
    ];

    /**
     * Return dropdown options `[key => "Label (WW/PT/QA)"]` for the 4 DepEd SHS tracks.
     *
     * @return array<string, string>
     */
    public static function shsTrackOptions(): array
    {
        $options = [];
        foreach (self::SHS_TRACKS as $key => $track) {
            $options[$key] = "{$track['label']} ({$track['ww']}% WW / {$track['pt']}% PT / {$track['qa']}% QA)";
        }

        return $options;
    }

    /**
     * Match a raw DepEd track name (e.g. from `'INPUT DATA'!AE8`) or exact `(WW, PT, QA)` weights
     * to one of the 4 canonical `SHS_TRACKS` keys.
     */
    public static function resolveShsTrackKey(
        ?string $rawTrackLabel = null,
        ?float $ww = null,
        ?float $pt = null,
        ?float $qa = null,
    ): ?string {
        $label = mb_strtolower(trim((string) $rawTrackLabel));

        if ($label !== '') {
            if (str_contains($label, 'tvl') || str_contains($label, 'sports') || str_contains($label, 'arts')) {
                return 'tvl_sports_arts';
            }

            if (str_contains($label, 'immersion') || str_contains($label, 'culminating')) {
                return 'work_immersion';
            }

            if (str_contains($label, 'academic')) {
                return 'academic_track';
            }

            if (str_contains($label, 'core')) {
                return 'core_subject';
            }
        }

        if ($ww !== null && $pt !== null && $qa !== null) {
            foreach (self::SHS_TRACKS as $key => $track) {
                if (
                    abs($ww - $track['ww']) < 0.01
                    && abs($pt - $track['pt']) < 0.01
                    && abs($qa - $track['qa']) < 0.01
                ) {
                    return $key;
                }
            }
        }

        return null;
    }

    /**
     * Apply one of the 4 official DepEd SHS track presets to a `formula_spec` array.
     *
     * @param  array<string, mixed>  $formulaSpec
     * @return array<string, mixed>
     */
    public static function applyShsTrack(array $formulaSpec, string $trackKey): array
    {
        if (! isset(self::SHS_TRACKS[$trackKey])) {
            return $formulaSpec;
        }

        $track = self::SHS_TRACKS[$trackKey];

        $formulaSpec['shs_track'] = $trackKey;
        $formulaSpec['transmutation'] = 'deped_shs';
        $formulaSpec['rounding_mode'] = 'half_up';
        $formulaSpec['components'] = [
            [
                'key' => 'written_work',
                'label' => 'Written Work',
                'task_type' => 'Written Work',
                'weight_percent' => $track['ww'],
            ],
            [
                'key' => 'performance_task',
                'label' => 'Performance Task',
                'task_type' => 'Performance Task',
                'weight_percent' => $track['pt'],
            ],
            [
                'key' => 'quarterly_assessment',
                'label' => 'Quarterly Assessment',
                'task_type' => 'Quarterly Assessment',
                'weight_percent' => $track['qa'],
            ],
        ];

        return $formulaSpec;
    }

    public static function shsTrackSummary(string $trackKey): string
    {
        if (! isset(self::SHS_TRACKS[$trackKey])) {
            return 'DepEd Senior High School Grading Formula with DepEd transmutation.';
        }

        $track = self::SHS_TRACKS[$trackKey];

        return "DepEd SHS — {$track['label']}: Written Work ({$track['ww']}%) + Performance Tasks ({$track['pt']}%) + Quarterly Assessment ({$track['qa']}%) with DepEd transmutation.";
    }

    /**
     * Recalculate every row in a grading sheet deterministically from formula_spec + columns + scores.
     *
     * @param  array<string, mixed>  $formulaSpec
     * @param  list<array<string, mixed>>  $columns
     * @param  list<array<string, mixed>>  $rows
     * @return list<array<string, mixed>>
     */
    public function recalculateRows(array $formulaSpec, array $columns, array $rows): array
    {
        return array_map(
            fn (array $row): array => $this->recalculateRow($formulaSpec, $columns, $row),
            $rows,
        );
    }

    /**
     * @param  array<string, mixed>  $formulaSpec
     * @param  list<array<string, mixed>>  $columns
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>
     */
    public function recalculateRow(array $formulaSpec, array $columns, array $row): array
    {
        $scores = is_array($row['scores'] ?? null) ? $row['scores'] : [];
        $components = is_array($formulaSpec['components'] ?? null) ? $formulaSpec['components'] : [];
        $transmutation = (string) ($formulaSpec['transmutation'] ?? 'none');
        $roundingMode = (string) ($formulaSpec['rounding_mode'] ?? 'half_up');

        $initialGrade = $this->computeInitialGrade($components, $columns, $scores, $transmutation);

        if ($initialGrade === null) {
            $row['initial_grade'] = null;
            $row['computed_grade'] = null;
            $row['delta_warning'] = false;

            return $row;
        }

        $row['initial_grade'] = round($initialGrade, 2);

        $final = $transmutation === 'deped_shs'
            ? (float) $this->transmuteDepEd($initialGrade)
            : $initialGrade;

        $row['computed_grade'] = $roundingMode === 'half_up'
            ? (int) round($final, 0, PHP_ROUND_HALF_UP)
            : round($final, 2);

        $excelCached = isset($row['excel_cached_grade']) && is_numeric($row['excel_cached_grade'])
            ? (float) $row['excel_cached_grade']
            : null;

        $row['delta_warning'] = $excelCached !== null
            && abs((float) $row['computed_grade'] - $excelCached) > 0.6;

        return $row;
    }

    /**
     * @param  list<array<string, mixed>>  $components
     * @param  list<array<string, mixed>>  $columns
     * @param  array<string, mixed>  $scores
     */
    private function computeInitialGrade(array $components, array $columns, array $scores, string $transmutation = 'none'): ?float
    {
        if ($columns === []) {
            return null;
        }

        // If the student has no recorded scores at all on this sheet, keep grade blank ("—").
        $hasAnyRowScore = false;
        foreach ($columns as $col) {
            $colKey = (string) ($col['key'] ?? '');
            $rawScore = $scores[$colKey] ?? null;
            if ($rawScore !== null && $rawScore !== '' && is_numeric($rawScore)) {
                $hasAnyRowScore = true;
                break;
            }
        }

        if (! $hasAnyRowScore) {
            return null;
        }

        $componentWeights = [];
        foreach ($components as $component) {
            $key = (string) ($component['key'] ?? '');
            $weight = (float) ($component['weight_percent'] ?? 0);
            if ($key !== '' && $weight > 0) {
                $componentWeights[$key] = $weight;
            }
        }

        // If weighted components are configured and columns reference them, compute weighted sum.
        // Blank scores in an active column count as 0 against that component's total HPS, matching Excel SUM()/HPS.
        if ($componentWeights !== []) {
            $weightedSum = 0.0;
            $activeWeightTotal = 0.0;

            foreach ($componentWeights as $compKey => $weight) {
                $earned = 0.0;
                $possible = 0.0;

                foreach ($columns as $col) {
                    if (($col['weight_group'] ?? null) !== $compKey) {
                        continue;
                    }

                    $colKey = (string) ($col['key'] ?? '');
                    $maxPoints = (float) ($col['max_points'] ?? 0);
                    if ($maxPoints <= 0) {
                        continue;
                    }

                    $possible += $maxPoints;

                    $rawScore = $scores[$colKey] ?? null;
                    if ($rawScore !== null && $rawScore !== '' && is_numeric($rawScore)) {
                        $earned += (float) $rawScore;
                    }
                }

                if ($possible > 0) {
                    $componentGrade = $transmutation === 'dccp_college'
                        ? $this->dccpCollegeEquivalent($earned, $possible)
                        : ($earned / $possible) * 100.0;

                    $weightedSum += $componentGrade * ($weight / 100.0);
                    $activeWeightTotal += $weight;
                }
            }

            if ($activeWeightTotal > 0) {
                return ($weightedSum / $activeWeightTotal) * 100.0;
            }
        }

        // Fallback: straight total earned / total possible across all columns (blank = 0).
        $earned = 0.0;
        $possible = 0.0;

        foreach ($columns as $col) {
            $colKey = (string) ($col['key'] ?? '');
            $maxPoints = (float) ($col['max_points'] ?? 0);
            if ($maxPoints <= 0) {
                continue;
            }

            $possible += $maxPoints;

            $rawScore = $scores[$colKey] ?? null;
            if ($rawScore !== null && $rawScore !== '' && is_numeric($rawScore)) {
                $earned += (float) $rawScore;
            }
        }

        if ($possible <= 0) {
            return null;
        }

        return $transmutation === 'dccp_college'
            ? $this->dccpCollegeEquivalent($earned, $possible)
            : ($earned / $possible) * 100.0;
    }

    /**
     * Exact DCCP College component equivalent formula:
     * - earned >= max/2: 75 + (((2*earned - max) / max) * 23)
     * - earned <  max/2: 70 + (10 * earned / max)
     */
    public function dccpCollegeEquivalent(float $earned, float $max): float
    {
        if ($max <= 0) {
            return 70.0;
        }

        if ($earned >= ($max / 2.0)) {
            return 75.0 + ((((2.0 * $earned) - $max) / $max) * 23.0);
        }

        return 70.0 + ((10.0 * $earned) / $max);
    }

    public function transmuteDepEd(float $initialGrade): int
    {
        $clamped = max(0.0, min(100.0, $initialGrade));

        foreach (self::DEPED_TRANSMUTATION as $band) {
            if ($clamped >= $band['min']) {
                return $band['grade'];
            }
        }

        return 60;
    }

    /**
     * Compute College FFG using 30% Prelim + 30% Midterm + 40% Final (TFG).
     * Always rounds FFG to a whole number (half-up).
     *
     * @return array{
     *     raw_ffg: float|null,
     *     ffg: int|null,
     *     provisional_average: float|null,
     *     remarks: string|null,
     *     is_complete: bool,
     * }
     */
    public static function computeCollegeFfg(
        ?float $prelim,
        ?float $midterm,
        ?float $final,
        ?string $remarkOverride = null,
    ): array {
        $periodValues = [
            'Prelim' => $prelim,
            'Midterm' => $midterm,
            'Final' => $final,
        ];

        $weightedSum = 0.0;
        $activeWeight = 0.0;

        foreach (Section::COLLEGE_FFG_WEIGHTS as $period => $weight) {
            $value = $periodValues[$period] ?? null;
            if ($value === null) {
                continue;
            }

            $weightedSum += $value * $weight;
            $activeWeight += $weight;
        }

        if ($activeWeight <= 0.0) {
            return [
                'raw_ffg' => null,
                'ffg' => null,
                'provisional_average' => null,
                'remarks' => self::resolveCollegeFfgRemark(null, $remarkOverride),
                'is_complete' => false,
            ];
        }

        if ($prelim !== null && $midterm !== null && $final !== null) {
            $ffg = (int) round($weightedSum, 0, PHP_ROUND_HALF_UP);

            return [
                'raw_ffg' => round($weightedSum, 2),
                'ffg' => $ffg,
                'provisional_average' => round($weightedSum, 2),
                'remarks' => self::resolveCollegeFfgRemark($ffg, $remarkOverride),
                'is_complete' => true,
            ];
        }

        return [
            'raw_ffg' => null,
            'ffg' => null,
            'provisional_average' => round($weightedSum / $activeWeight, 2),
            'remarks' => self::resolveCollegeFfgRemark(null, $remarkOverride),
            'is_complete' => false,
        ];
    }

    public static function resolveCollegeFfgRemark(?int $ffg, ?string $remarkOverride = null): ?string
    {
        $override = strtoupper(trim((string) $remarkOverride));
        if ($override !== '' && in_array($override, Section::COLLEGE_FFG_SPECIAL_REMARKS, true)) {
            return $override;
        }

        if ($ffg === null) {
            return null;
        }

        if ($ffg >= Section::COLLEGE_FFG_OUTSTANDING_GRADE) {
            return 'OUTSTANDING';
        }

        return $ffg >= Section::COLLEGE_FFG_PASSING_GRADE ? 'PASSED' : 'FAILED';
    }

    /**
     * Compute DepEd SHS Final Semestral Grade as ROUND(AVERAGE(Q1, Q2), 0) half-up,
     * with PASSED (>= 75) / FAILED (< 75) remarks.
     *
     * @return array{
     *     raw_average: float|null,
     *     final_grade: int|null,
     *     remarks: string|null,
     *     is_complete: bool,
     * }
     */
    public static function computeShsSemestralGrade(?float $firstQuarter, ?float $secondQuarter): array
    {
        if ($firstQuarter === null || $secondQuarter === null) {
            return [
                'raw_average' => null,
                'final_grade' => null,
                'remarks' => null,
                'is_complete' => false,
            ];
        }

        $raw = ($firstQuarter + $secondQuarter) / 2.0;
        $final = (int) round($raw, 0, PHP_ROUND_HALF_UP);

        return [
            'raw_average' => round($raw, 2),
            'final_grade' => $final,
            'remarks' => $final >= Section::SHS_PASSING_GRADE ? 'PASSED' : 'FAILED',
            'is_complete' => true,
        ];
    }
}
