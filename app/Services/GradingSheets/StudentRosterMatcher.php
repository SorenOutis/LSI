<?php

namespace App\Services\GradingSheets;

use App\Models\GradingSheet;
use App\Models\Section;
use App\Models\User;
use Illuminate\Support\Collection;

class StudentRosterMatcher
{
    /**
     * Match raw Excel student rows against enrolled students in a section,
     * also reusing any previous manual name-to-account links from earlier grading sheets.
     *
     * @param  list<array<string, mixed>>  $rows
     * @return list<array<string, mixed>>
     */
    public function matchRows(Section $section, array $rows): array
    {
        /** @var Collection<int, User> $students */
        $students = $section->users()
            ->select(['users.id', 'users.name', 'users.email'])
            ->get();

        $rememberedLinks = $this->loadRememberedLinks($section);

        $byEmail = [];
        $byNormalizedName = [];
        $normalizedRoster = [];

        foreach ($students as $student) {
            if ($student->email) {
                $byEmail[mb_strtolower(trim($student->email))] = $student;
            }

            $norm = $this->normalizeName($student->name);
            $byNormalizedName[$norm] = $student;
            $normalizedRoster[] = [
                'student' => $student,
                'normalized' => $norm,
                'tokens' => $this->nameTokens($norm),
            ];
        }

        return array_map(function (array $row) use ($byEmail, $byNormalizedName, $normalizedRoster, $rememberedLinks): array {
            $rawName = trim((string) ($row['raw_name'] ?? ''));
            $rawId = trim((string) ($row['student_id_code'] ?? ''));

            if ($rawId !== '' && isset($byEmail[mb_strtolower($rawId)])) {
                $matched = $byEmail[mb_strtolower($rawId)];
                $row['user_id'] = (int) $matched->id;
                $row['matched_name'] = $matched->name;
                $row['match_confidence'] = 100;

                return $row;
            }

            if ($rawName === '') {
                $row['user_id'] = null;
                $row['matched_name'] = null;
                $row['match_confidence'] = 0;

                return $row;
            }

            $norm = $this->normalizeName($rawName);

            if (isset($rememberedLinks[$norm])) {
                $matched = $rememberedLinks[$norm];
                $row['user_id'] = (int) $matched['id'];
                $row['matched_name'] = $matched['name'];
                $row['match_confidence'] = 100;

                return $row;
            }

            if (isset($byNormalizedName[$norm])) {
                $matched = $byNormalizedName[$norm];
                $row['user_id'] = (int) $matched->id;
                $row['matched_name'] = $matched->name;
                $row['match_confidence'] = 100;

                return $row;
            }

            $bestStudent = null;
            $bestScore = 0.0;
            $rowTokens = $this->nameTokens($norm);

            foreach ($normalizedRoster as $candidate) {
                similar_text($norm, $candidate['normalized'], $percent);

                // Token overlap handles "Dela Cruz, Juan M." vs "Juan Dela Cruz" reliably.
                if ($rowTokens !== [] && $candidate['tokens'] !== []) {
                    $shared = count(array_intersect($rowTokens, $candidate['tokens']));
                    $maxOverlap = ($shared / max(count($rowTokens), count($candidate['tokens']))) * 100.0;
                    $minOverlap = ($shared / min(count($rowTokens), count($candidate['tokens']))) * 100.0;
                    // If every token of the shorter name (at least 2 tokens) is contained in the longer name, treat as strong match.
                    $subsetScore = ($shared >= 2 && $minOverlap >= 99.0) ? 95.0 : 0.0;
                    $percent = max($percent, $maxOverlap, $subsetScore);
                }

                if ($percent > $bestScore) {
                    $bestScore = $percent;
                    $bestStudent = $candidate['student'];
                }
            }

            if ($bestStudent && $bestScore >= 72.0) {
                $row['user_id'] = (int) $bestStudent->id;
                $row['matched_name'] = $bestStudent->name;
                $row['match_confidence'] = (int) round($bestScore);
            } else {
                $row['user_id'] = null;
                $row['matched_name'] = null;
                $row['match_confidence'] = 0;
            }

            return $row;
        }, $rows);
    }

    /**
     * Load previously linked Excel names -> user accounts from earlier grading sheets in this section/workspace.
     *
     * @return array<string, array{id: int, name: string}>
     */
    private function loadRememberedLinks(Section $section): array
    {
        $sheets = GradingSheet::query()
            ->where(function ($query) use ($section): void {
                $query->where('section_id', $section->id);
                if ($section->workspace_id) {
                    $query->orWhere('workspace_id', $section->workspace_id);
                }
            })
            ->latest('updated_at')
            ->limit(25)
            ->get(['rows']);

        $links = [];
        foreach ($sheets as $sheet) {
            foreach ($sheet->rows ?? [] as $row) {
                $userId = $row['user_id'] ?? null;
                $rawName = trim((string) ($row['raw_name'] ?? ''));
                if (! $userId || $rawName === '') {
                    continue;
                }

                $norm = $this->normalizeName($rawName);
                if ($norm !== '' && ! isset($links[$norm])) {
                    $links[$norm] = [
                        'id' => (int) $userId,
                        'name' => (string) ($row['matched_name'] ?? ''),
                    ];
                }
            }
        }

        if ($links !== []) {
            $usersById = User::query()
                ->whereIn('id', array_column($links, 'id'))
                ->pluck('name', 'id')
                ->all();

            foreach ($links as $norm => $entry) {
                if (! isset($usersById[$entry['id']])) {
                    unset($links[$norm]);
                } else {
                    $links[$norm]['name'] = (string) $usersById[$entry['id']];
                }
            }
        }

        return $links;
    }

    private function normalizeName(string $name): string
    {
        $clean = mb_strtolower($name);
        // Strip leading numbering like "1. " or "01) "
        $clean = preg_replace('/^\s*\d+[\.\)\-\s]+/u', '', $clean) ?? $clean;
        // Strip common suffixes and punctuation
        $clean = preg_replace('/\b(jr|sr|ii|iii|iv)\b\.?/u', ' ', $clean) ?? $clean;
        $clean = preg_replace('/[^\p{L}\p{N}\s]+/u', ' ', $clean) ?? $clean;
        $clean = preg_replace('/\s+/u', ' ', trim($clean)) ?? trim($clean);

        return $clean;
    }

    /** @return list<string> */
    private function nameTokens(string $normalized): array
    {
        if ($normalized === '') {
            return [];
        }

        $parts = array_values(array_filter(
            explode(' ', $normalized),
            fn (string $part): bool => mb_strlen($part) > 1,
        ));
        sort($parts);

        return $parts;
    }
}
