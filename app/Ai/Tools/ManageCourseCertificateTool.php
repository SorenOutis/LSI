<?php

namespace App\Ai\Tools;

use App\Models\Course;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Str;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Stringable;

class ManageCourseCertificateTool extends PendingWriteTool implements Tool
{
    public function name(): string
    {
        return 'manage_course_certificate';
    }

    public function description(): Stringable|string
    {
        return 'Prepare updates to a course’s learner badge metadata (learner_badge_name, learner_badge_description) and certificate text overlay settings (name_x, name_y, name_color, name_size, show_date, date_y, show_code, code_size, code_x, code_y, verify_x, verify_y) for human review. Never writes directly; stages an approval card.';
    }

    public function handle(Request $request): Stringable|string
    {
        if ($error = $this->adminError()) {
            return $error;
        }

        $workspaceId = $this->workspaceId();
        $courseId = (int) ($request['course_id'] ?? 0);

        $course = Course::query()
            ->withoutGlobalScope('workspace')
            ->where('workspace_id', $workspaceId)
            ->whereKey($courseId)
            ->first();

        if (! $course) {
            return "Error: course #{$courseId} not found in this workspace. Check courses_admin for valid course IDs.";
        }

        $all = $request->all();
        $changes = [];
        $preview = [
            ['field' => 'Course', 'before' => "{$course->name} (#{$course->id})", 'after' => null],
        ];

        if (array_key_exists('certificate_status', $all)) {
            $status = trim((string) $all['certificate_status']);
            if (! in_array($status, [Course::CERTIFICATE_ENABLED, Course::CERTIFICATE_COMING_SOON, Course::CERTIFICATE_DISABLED], true)) {
                return 'Error: certificate_status must be "enabled", "coming_soon", or "disabled".';
            }
            if ($status !== $course->certificateStatus()) {
                $changes['certificate_status'] = $status;
                $preview[] = ['field' => 'Certificate Status', 'before' => $course->certificateStatus(), 'after' => $status];
            }
        }

        if (array_key_exists('learner_badge_name', $all)) {
            $badgeName = Str::limit(trim((string) $all['learner_badge_name']), 160, '') ?: null;
            if ($badgeName !== $course->learner_badge_name) {
                $changes['learner_badge_name'] = $badgeName;
                $preview[] = ['field' => 'Learner Badge Name', 'before' => $course->learner_badge_name ?? 'None', 'after' => $badgeName ?? 'None'];
            }
        }

        if (array_key_exists('learner_badge_description', $all)) {
            $badgeDesc = Str::limit(trim((string) $all['learner_badge_description']), 500, '') ?: null;
            if ($badgeDesc !== $course->learner_badge_description) {
                $changes['learner_badge_description'] = $badgeDesc;
                $preview[] = ['field' => 'Learner Badge Description', 'before' => $course->learner_badge_description ?? 'None', 'after' => $badgeDesc ?? 'None'];
            }
        }

        if (array_key_exists('certificate_signatory_name', $all)) {
            $sigName = Str::limit(trim((string) $all['certificate_signatory_name']), 160, '') ?: null;
            if ($sigName !== $course->certificate_signatory_name) {
                $changes['certificate_signatory_name'] = $sigName;
                $preview[] = ['field' => 'Signatory Printed Name', 'before' => $course->certificate_signatory_name ?? 'None', 'after' => $sigName ?? 'None'];
            }
        }

        if (array_key_exists('certificate_signatory_title', $all)) {
            $sigTitle = Str::limit(trim((string) $all['certificate_signatory_title']), 160, '') ?: null;
            if ($sigTitle !== $course->certificate_signatory_title) {
                $changes['certificate_signatory_title'] = $sigTitle;
                $preview[] = ['field' => 'Signatory Title', 'before' => $course->certificate_signatory_title ?? 'None', 'after' => $sigTitle ?? 'None'];
            }
        }

        $currentConfig = $course->normalizedCertificateConfig();
        $nextConfig = $currentConfig;

        if (array_key_exists('name_x', $all)) {
            $nextConfig['name_x'] = max(10, min(90, (int) $all['name_x']));
        }
        if (array_key_exists('name_y', $all)) {
            $nextConfig['name_y'] = max(10, min(90, (int) $all['name_y']));
        }
        if (array_key_exists('name_color', $all)) {
            $color = trim((string) $all['name_color']);
            if (preg_match('/^#[0-9a-fA-F]{3,8}$/', $color) === 1) {
                $nextConfig['name_color'] = $color;
            }
        }
        if (array_key_exists('name_size', $all)) {
            $size = trim((string) $all['name_size']);
            if (in_array($size, ['sm', 'md', 'lg', 'xl'], true)) {
                $nextConfig['name_size'] = $size;
            }
        }
        if (array_key_exists('show_date', $all)) {
            $nextConfig['show_date'] = (bool) $all['show_date'];
        }
        if (array_key_exists('date_x', $all)) {
            $nextConfig['date_x'] = max(10, min(90, (int) $all['date_x']));
        }
        if (array_key_exists('date_y', $all)) {
            $nextConfig['date_y'] = max(15, min(95, (int) $all['date_y']));
        }
        if (array_key_exists('signature_x', $all)) {
            $nextConfig['signature_x'] = max(10, min(90, (int) $all['signature_x']));
        }
        if (array_key_exists('signature_y', $all)) {
            $nextConfig['signature_y'] = max(15, min(95, (int) $all['signature_y']));
        }
        if (array_key_exists('show_code', $all)) {
            $nextConfig['show_code'] = (bool) $all['show_code'];
        }
        if (array_key_exists('code_size', $all)) {
            $size = trim((string) $all['code_size']);
            if (in_array($size, ['sm', 'md', 'lg', 'xl'], true)) {
                $nextConfig['code_size'] = $size;
            }
        }
        if (array_key_exists('code_x', $all)) {
            $nextConfig['code_x'] = max(10, min(90, (int) $all['code_x']));
        }
        if (array_key_exists('code_y', $all)) {
            $nextConfig['code_y'] = max(15, min(95, (int) $all['code_y']));
        }
        if (array_key_exists('verify_x', $all)) {
            $nextConfig['verify_x'] = max(10, min(90, (int) $all['verify_x']));
        }
        if (array_key_exists('verify_y', $all)) {
            $nextConfig['verify_y'] = max(15, min(95, (int) $all['verify_y']));
        }

        if ($nextConfig !== $currentConfig) {
            $changes['certificate_config'] = $nextConfig;
            $preview[] = [
                'field' => 'Certificate Overlay',
                'before' => "pos ({$currentConfig['name_x']}%, {$currentConfig['name_y']}%), {$currentConfig['name_size']}, {$currentConfig['name_color']}",
                'after' => "pos ({$nextConfig['name_x']}%, {$nextConfig['name_y']}%), {$nextConfig['name_size']}, {$nextConfig['name_color']}",
            ];
        }

        if ($changes === []) {
            return "No certificate or learner badge changes were specified for course \"{$course->name}\" (#{$course->id}).";
        }

        return $this->stageAction(
            'manage_course_certificate',
            'Update course certificate & badge',
            "Update certificate and learner badge settings for \"{$course->name}\" (#{$course->id}).",
            [
                'course_id' => $course->id,
                'changes' => $changes,
                'expected_updated_at' => $course->updated_at?->toJSON(),
            ],
            $preview,
        );
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'course_id' => $schema->integer()->description('Target course ID.')->required(),
            'certificate_status' => $schema->string()->description('Certificate availability: "enabled", "coming_soon", or "disabled".'),
            'certificate_signatory_name' => $schema->string()->description('Printed name shown below/over the authorized signature.'),
            'certificate_signatory_title' => $schema->string()->description('Optional title shown under the signatory printed name.'),
            'learner_badge_name' => $schema->string()->description('Optional learner badge title awarded upon 100% course completion.'),
            'learner_badge_description' => $schema->string()->description('Optional short description of the learner badge.'),
            'name_x' => $schema->integer()->description('Horizontal position % for student name on certificate (10-90).'),
            'name_y' => $schema->integer()->description('Vertical position % for student name on certificate (10-90).'),
            'name_color' => $schema->string()->description('Hex colour for certificate text (default #FFFFFF for dark templates).'),
            'name_size' => $schema->string()->description('Student name size preset: sm, md, lg, or xl.'),
            'show_date' => $schema->boolean()->description('Whether to render the completion date on the certificate.'),
            'date_x' => $schema->integer()->description('Horizontal position % for completion date (10-90).'),
            'date_y' => $schema->integer()->description('Vertical position % for completion date (15-95).'),
            'signature_x' => $schema->integer()->description('Horizontal position % for authorized signature & printed name (10-90).'),
            'signature_y' => $schema->integer()->description('Vertical position % for authorized signature & printed name (15-95).'),
            'show_code' => $schema->boolean()->description('Whether to render the Certificate ID and Verify ID on the certificate.'),
            'code_size' => $schema->string()->description('Bottom line text size preset for the completion date, Certificate ID and Verify ID: sm, md, lg, or xl.'),
            'code_x' => $schema->integer()->description('Horizontal position % for the Certificate ID (10-90).'),
            'code_y' => $schema->integer()->description('Vertical position % for the Certificate ID (15-95).'),
            'verify_x' => $schema->integer()->description('Horizontal position % for the Verify ID (10-90).'),
            'verify_y' => $schema->integer()->description('Vertical position % for the Verify ID (15-95).'),
        ];
    }
}
