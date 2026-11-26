<?php

namespace App\Services\GradingSheets;

use App\Models\Section;
use App\Models\Setting;
use App\Models\User;

class FfgReportConfigService
{
    /**
     * Resolve effective signatory and certification config for a College section,
     * merging workspace defaults with optional per-section overrides.
     *
     * @return array{
     *     prepared_by_name: string,
     *     prepared_by_title: string,
     *     noted_by_name: string,
     *     noted_by_title: string,
     *     submitted_to_name: string,
     *     submitted_to_title: string,
     *     certification_text: string,
     *     has_section_override: bool,
     * }
     */
    public function resolveForSection(Section $section, ?User $fallbackInstructor = null): array
    {
        $defaults = [
            'prepared_by_name' => trim((string) Setting::get('ffg_prepared_by_name', $fallbackInstructor?->name ?? '')),
            'prepared_by_title' => trim((string) Setting::get('ffg_prepared_by_title', 'Instructor')) ?: 'Instructor',
            'noted_by_name' => trim((string) Setting::get('ffg_noted_by_name', '')),
            'noted_by_title' => trim((string) Setting::get('ffg_noted_by_title', 'VP for Academic Affairs')) ?: 'VP for Academic Affairs',
            'submitted_to_name' => trim((string) Setting::get('ffg_submitted_to_name', '')),
            'submitted_to_title' => trim((string) Setting::get('ffg_submitted_to_title', 'School Registrar')) ?: 'School Registrar',
            'certification_text' => trim((string) Setting::get('ffg_certification_text', Section::DEFAULT_FFG_CERTIFICATION))
                ?: Section::DEFAULT_FFG_CERTIFICATION,
        ];

        $settings = is_array($section->ffg_settings) ? $section->ffg_settings : [];
        $overrides = is_array($settings['signatories'] ?? null) ? $settings['signatories'] : [];
        $hasSectionOverride = false;

        foreach (array_keys($defaults) as $field) {
            if (! array_key_exists($field, $overrides)) {
                continue;
            }

            $val = trim((string) $overrides[$field]);
            if ($val !== '') {
                $defaults[$field] = $val;
                $hasSectionOverride = true;
            }
        }

        $defaults['has_section_override'] = $hasSectionOverride;

        return $defaults;
    }

    /**
     * Persist workspace-level FFG signatory defaults.
     *
     * @param  array<string, mixed>  $config
     */
    public function saveWorkspaceDefaults(array $config): void
    {
        $keys = [
            'prepared_by_name' => 'ffg_prepared_by_name',
            'prepared_by_title' => 'ffg_prepared_by_title',
            'noted_by_name' => 'ffg_noted_by_name',
            'noted_by_title' => 'ffg_noted_by_title',
            'submitted_to_name' => 'ffg_submitted_to_name',
            'submitted_to_title' => 'ffg_submitted_to_title',
            'certification_text' => 'ffg_certification_text',
        ];

        foreach ($keys as $field => $settingKey) {
            Setting::set($settingKey, trim((string) ($config[$field] ?? '')));
        }
    }

    /**
     * Persist per-section signatory overrides on `sections.ffg_settings`.
     *
     * @param  array<string, mixed>  $config
     */
    public function saveSectionOverrides(Section $section, array $config): void
    {
        $settings = is_array($section->ffg_settings) ? $section->ffg_settings : [];
        $settings['signatories'] = [
            'prepared_by_name' => trim((string) ($config['prepared_by_name'] ?? '')),
            'prepared_by_title' => trim((string) ($config['prepared_by_title'] ?? 'Instructor')),
            'noted_by_name' => trim((string) ($config['noted_by_name'] ?? '')),
            'noted_by_title' => trim((string) ($config['noted_by_title'] ?? 'VP for Academic Affairs')),
            'submitted_to_name' => trim((string) ($config['submitted_to_name'] ?? '')),
            'submitted_to_title' => trim((string) ($config['submitted_to_title'] ?? 'School Registrar')),
            'certification_text' => trim((string) ($config['certification_text'] ?? Section::DEFAULT_FFG_CERTIFICATION)),
        ];

        $section->ffg_settings = $settings;
        $section->save();
    }

    public function clearSectionOverrides(Section $section): void
    {
        $settings = is_array($section->ffg_settings) ? $section->ffg_settings : [];
        if (! array_key_exists('signatories', $settings)) {
            return;
        }

        unset($settings['signatories']);
        $section->ffg_settings = $settings !== [] ? $settings : null;
        $section->save();
    }

    /**
     * @return array<string, string>
     */
    public function getRemarkOverrides(Section $section): array
    {
        $settings = is_array($section->ffg_settings) ? $section->ffg_settings : [];
        $raw = is_array($settings['remark_overrides'] ?? null) ? $settings['remark_overrides'] : [];
        $clean = [];

        foreach ($raw as $entryKey => $remark) {
            $normalized = strtoupper(trim((string) $remark));
            if (in_array($normalized, Section::COLLEGE_FFG_SPECIAL_REMARKS, true)) {
                $clean[(string) $entryKey] = $normalized;
            }
        }

        return $clean;
    }

    public function setRemarkOverride(Section $section, string $entryKey, ?string $remark): void
    {
        $entryKey = trim($entryKey);
        if ($entryKey === '') {
            return;
        }

        $settings = is_array($section->ffg_settings) ? $section->ffg_settings : [];
        $overrides = is_array($settings['remark_overrides'] ?? null) ? $settings['remark_overrides'] : [];
        $normalized = strtoupper(trim((string) $remark));

        if ($normalized !== '' && in_array($normalized, Section::COLLEGE_FFG_SPECIAL_REMARKS, true)) {
            $overrides[$entryKey] = $normalized;
        } else {
            unset($overrides[$entryKey]);
        }

        if ($overrides !== []) {
            $settings['remark_overrides'] = $overrides;
        } else {
            unset($settings['remark_overrides']);
        }

        $section->ffg_settings = $settings !== [] ? $settings : null;
        $section->save();
    }
}
