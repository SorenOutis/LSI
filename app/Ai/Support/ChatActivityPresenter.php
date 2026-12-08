<?php

declare(strict_types=1);

namespace App\Ai\Support;

use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Laravel\Ai\Streaming\Events\ToolCall;
use Laravel\Ai\Streaming\Events\ToolResult;

/**
 * Converts Laravel AI SDK stream events into quiet, human-readable timeline
 * steps with semantic icons and inline entity micro-pills.
 */
final class ChatActivityPresenter
{
    /**
     * @var array<string, array{icon: string, label: string}>
     */
    private const TOOL_DESCRIPTIONS = [
        'workspace_overview' => ['icon' => 'chart', 'label' => 'Reviewing workspace overview'],
        'students' => ['icon' => 'users', 'label' => 'Looking up enrolled students'],
        'user_activity' => ['icon' => 'chart', 'label' => 'Checking student activity'],
        'at_risk_students' => ['icon' => 'users', 'label' => 'Checking students needing support'],
        'section_performance' => ['icon' => 'chart', 'label' => 'Analyzing section performance'],
        'leaderboard' => ['icon' => 'trophy', 'label' => 'Checking leaderboard standings'],
        'ai_action_log' => ['icon' => 'shield', 'label' => 'Checking recent approval history'],
        'support_tickets' => ['icon' => 'file-text', 'label' => 'Reading support tickets'],
        'exams_admin' => ['icon' => 'calendar', 'label' => 'Checking exams in the workspace'],
        'courses_admin' => ['icon' => 'book', 'label' => 'Reading workspace courses'],
        'sections_admin' => ['icon' => 'users', 'label' => 'Checking class sections'],
        'assignments_admin' => ['icon' => 'file-text', 'label' => 'Checking workspace assignments'],
        'announcements_admin' => ['icon' => 'megaphone', 'label' => 'Reading school announcements'],
        'materials_admin' => ['icon' => 'book', 'label' => 'Reading learning materials'],
        'research_topic' => ['icon' => 'globe', 'label' => 'Researching the topic'],
        'read_url' => ['icon' => 'globe', 'label' => 'Reading the page'],
        'activity_tasks_admin' => ['icon' => 'file-text', 'label' => 'Checking activity tasks'],
        'submissions_to_grade' => ['icon' => 'file-text', 'label' => 'Reviewing submissions to grade'],
        'grades_admin' => ['icon' => 'chart', 'label' => 'Reviewing student grades'],
        'daily_report' => ['icon' => 'file-text', 'label' => 'Reading the daily report'],
        'list_workspaces' => ['icon' => 'globe', 'label' => 'Checking available workspaces'],
        'platform_counts' => ['icon' => 'chart', 'label' => 'Checking platform totals'],
        'failed_jobs' => ['icon' => 'shield', 'label' => 'Checking background job health'],
        'generate_exam_questions' => ['icon' => 'pen', 'label' => 'Drafting exam questions & answer key'],
        'create_exam' => ['icon' => 'pen', 'label' => 'Preparing the exam draft'],
        'update_exam' => ['icon' => 'pen', 'label' => 'Preparing exam updates'],
        'delete_exam' => ['icon' => 'shield', 'label' => 'Preparing exam removal for review'],
        'manage_exam_blocks' => ['icon' => 'shield', 'label' => 'Preparing exam access updates'],
        'record_grade' => ['icon' => 'pen', 'label' => 'Preparing the grade record'],
        'update_grade' => ['icon' => 'pen', 'label' => 'Preparing grade updates'],
        'delete_grade' => ['icon' => 'shield', 'label' => 'Preparing grade removal for review'],
        'grade_submission' => ['icon' => 'pen', 'label' => 'Preparing submission score & feedback'],
        'create_user' => ['icon' => 'users', 'label' => 'Preparing new user account'],
        'update_user' => ['icon' => 'users', 'label' => 'Preparing user profile updates'],
        'reset_user_password' => ['icon' => 'shield', 'label' => 'Preparing password reset'],
        'delete_user' => ['icon' => 'shield', 'label' => 'Preparing account removal for review'],
        'send_notification' => ['icon' => 'megaphone', 'label' => 'Preparing notification'],
        'create_section' => ['icon' => 'users', 'label' => 'Preparing new class section'],
        'update_section' => ['icon' => 'users', 'label' => 'Preparing section updates'],
        'delete_section' => ['icon' => 'shield', 'label' => 'Preparing section removal for review'],
        'create_course' => ['icon' => 'book', 'label' => 'Preparing new course'],
        'update_course' => ['icon' => 'book', 'label' => 'Preparing course updates'],
        'delete_course' => ['icon' => 'shield', 'label' => 'Preparing course removal for review'],
        'manage_course_module' => ['icon' => 'book', 'label' => 'Preparing course module update'],
        'assign_courses_to_sections' => ['icon' => 'users', 'label' => 'Preparing bulk course visibility update'],
        'manage_course_certificate' => ['icon' => 'trophy', 'label' => 'Preparing course certificate & badge update'],
        'post_announcement' => ['icon' => 'megaphone', 'label' => 'Drafting the announcement'],
        'update_announcement' => ['icon' => 'megaphone', 'label' => 'Preparing announcement updates'],
        'delete_announcement' => ['icon' => 'shield', 'label' => 'Preparing announcement removal'],
        'create_assignment' => ['icon' => 'pen', 'label' => 'Preparing the assignment draft'],
        'update_assignment' => ['icon' => 'pen', 'label' => 'Preparing assignment updates'],
        'delete_assignment' => ['icon' => 'shield', 'label' => 'Preparing assignment removal'],
        'create_learning_material' => ['icon' => 'book', 'label' => 'Preparing learning material'],
        'update_learning_material' => ['icon' => 'book', 'label' => 'Preparing material updates'],
        'delete_learning_material' => ['icon' => 'shield', 'label' => 'Preparing material removal'],
        'create_activity_task' => ['icon' => 'pen', 'label' => 'Preparing activity task'],
        'update_activity_task' => ['icon' => 'pen', 'label' => 'Preparing activity task updates'],
        'delete_activity_task' => ['icon' => 'shield', 'label' => 'Preparing activity task removal'],
        'record_activity_task_score' => ['icon' => 'pen', 'label' => 'Preparing activity task scores'],
        'award_student_xp' => ['icon' => 'trophy', 'label' => 'Preparing student XP reward'],
        'season_admin' => ['icon' => 'trophy', 'label' => 'Preparing season configuration'],
        'manage_badges_rewards' => ['icon' => 'trophy', 'label' => 'Preparing badges & rewards update'],
        'reply_support_ticket' => ['icon' => 'pen', 'label' => 'Drafting support ticket reply'],
        'manage_lesson' => ['icon' => 'book', 'label' => 'Preparing lesson updates'],
        'manage_lesson_quiz' => ['icon' => 'pen', 'label' => 'Preparing lesson quiz updates'],
        'manage_maintenance' => ['icon' => 'shield', 'label' => 'Preparing maintenance mode review'],
        'export_report' => ['icon' => 'file-text', 'label' => 'Preparing downloadable report'],
        'create_document' => ['icon' => 'file-text', 'label' => 'Drafting document'],
        'delegate_to_bot' => ['icon' => 'users', 'label' => 'Handing off to a specialist'],
        'remember_bot_memory' => ['icon' => 'sparkles', 'label' => 'Saving workspace memory'],
        // Student tools (ToolNameResolver returns class_basename when name() is not defined)
        'UserInfoTool' => ['icon' => 'users', 'label' => 'Reading your study profile'],
        'AssignmentsTool' => ['icon' => 'file-text', 'label' => 'Checking your assignments'],
        'UpcomingExamsTool' => ['icon' => 'calendar', 'label' => 'Checking upcoming exams'],
        'ExamResultsTool' => ['icon' => 'chart', 'label' => 'Reviewing your exam results'],
        'GradesTool' => ['icon' => 'chart', 'label' => 'Checking your subject grades'],
        'ProgressTool' => ['icon' => 'trophy', 'label' => 'Checking your level, XP & streak'],
        'LessonsTool' => ['icon' => 'book', 'label' => 'Checking your course lessons'],
        'AnnouncementsTool' => ['icon' => 'megaphone', 'label' => 'Reading school announcements'],
        'ClaimDailyXpTool' => ['icon' => 'trophy', 'label' => 'Claiming your daily XP reward'],
    ];

    /**
     * Pair ToolCall and ToolResult stream events into timeline step records.
     *
     * @param  Collection<int, mixed>  $events
     * @param  callable(string): string  $sanitize
     * @return list<array{
     *     id: string,
     *     tool: string,
     *     icon: string,
     *     label: string,
     *     status: string,
     *     pills: list<array{dot: string, code: ?string, label: string, tag: ?string}>
     * }>
     */
    public static function fromEvents(Collection $events, callable $sanitize): array
    {
        $steps = [];
        $indexByToolCallId = [];

        foreach ($events as $event) {
            if ($event instanceof ToolCall) {
                $toolName = $event->toolCall->name;
                $arguments = $event->toolCall->arguments;
                $described = self::describeTool($toolName, $arguments, $sanitize);

                $step = [
                    'id' => $event->toolCall->id !== '' ? $event->toolCall->id : ('step_'.count($steps)),
                    'tool' => $toolName,
                    'icon' => $described['icon'],
                    'label' => $described['label'],
                    'status' => 'completed',
                    'pills' => $described['pills'],
                ];

                $indexByToolCallId[$event->toolCall->id] = count($steps);
                $steps[] = $step;
            } elseif ($event instanceof ToolResult) {
                $toolId = $event->toolResult->id;
                $toolName = $event->toolResult->name;
                $resultPills = self::extractPills($toolName, (string) $event->toolResult->result, $sanitize);

                $stepIndex = $indexByToolCallId[$toolId] ?? null;

                if ($stepIndex === null) {
                    for ($i = count($steps) - 1; $i >= 0; $i--) {
                        if ($steps[$i]['tool'] === $toolName) {
                            $stepIndex = $i;
                            break;
                        }
                    }
                }

                if ($stepIndex !== null && isset($steps[$stepIndex])) {
                    $steps[$stepIndex]['status'] = $event->successful ? 'completed' : 'failed';
                    if ($resultPills !== []) {
                        $steps[$stepIndex]['pills'] = self::mergePills($steps[$stepIndex]['pills'], $resultPills);
                    }
                } else {
                    $described = self::describeTool($toolName, [], $sanitize);
                    $steps[] = [
                        'id' => $toolId !== '' ? $toolId : ('step_'.count($steps)),
                        'tool' => $toolName,
                        'icon' => $described['icon'],
                        'label' => $described['label'],
                        'status' => $event->successful ? 'completed' : 'failed',
                        'pills' => self::mergePills($described['pills'], $resultPills),
                    ];
                }
            }
        }

        return $steps;
    }

    /**
     * @param  array<string, mixed>  $arguments
     * @param  callable(string): string  $sanitize
     * @return array{icon: string, label: string, pills: list<array{dot: string, code: ?string, label: string, tag: ?string}>}
     */
    private static function describeTool(string $toolName, array $arguments, callable $sanitize): array
    {
        $meta = self::TOOL_DESCRIPTIONS[$toolName] ?? [
            'icon' => 'sparkles',
            'label' => self::humanizeToolName($toolName),
        ];

        $pills = [];

        if ($toolName === 'research_topic' && ! empty($arguments['topic'])) {
            $pills[] = [
                'dot' => 'slate',
                'code' => 'WEB',
                'label' => Str::limit($sanitize((string) $arguments['topic']), 44),
                'tag' => null,
            ];
        } elseif ($toolName === 'read_url' && ! empty($arguments['url'])) {
            $host = (string) parse_url((string) $arguments['url'], PHP_URL_HOST);
            $pills[] = [
                'dot' => 'slate',
                'code' => 'URL',
                'label' => Str::limit($sanitize($host !== '' ? $host : (string) $arguments['url']), 44),
                'tag' => null,
            ];
        } elseif ($toolName === 'delegate_to_bot' && ! empty($arguments['bot'])) {
            $pills[] = [
                'dot' => 'blue',
                'code' => 'BOT',
                'label' => Str::headline($sanitize((string) $arguments['bot'])),
                'tag' => 'queued',
            ];
        } elseif (ToolRegistry::isWrite($toolName)) {
            $title = $arguments['title'] ?? $arguments['name'] ?? null;
            if (is_string($title) && trim($title) !== '') {
                $pills[] = [
                    'dot' => 'amber',
                    'code' => null,
                    'label' => Str::limit($sanitize(trim($title)), 44),
                    'tag' => 'Needs review',
                ];
            } else {
                $pills[] = [
                    'dot' => 'amber',
                    'code' => null,
                    'label' => Str::headline($toolName),
                    'tag' => 'Needs review',
                ];
            }
        }

        return [
            'icon' => $meta['icon'],
            'label' => $meta['label'],
            'pills' => $pills,
        ];
    }

    /**
     * @param  callable(string): string  $sanitize
     * @return list<array{dot: string, code: ?string, label: string, tag: ?string}>
     */
    private static function extractPills(string $toolName, string $rawResult, callable $sanitize): array
    {
        $trimmed = trim($rawResult);
        if ($trimmed === '') {
            return [];
        }

        $decoded = json_decode($trimmed, true);
        if (! is_array($decoded)) {
            return [];
        }

        $pills = [];

        if ($toolName === 'workspace_overview') {
            if (isset($decoded['students'])) {
                $count = (int) $decoded['students'];
                $pills[] = [
                    'dot' => 'violet',
                    'code' => 'STU',
                    'label' => $count.' student'.($count === 1 ? '' : 's'),
                    'tag' => null,
                ];
            }
            if (is_array($decoded['sections'] ?? null)) {
                $count = count($decoded['sections']);
                $pills[] = [
                    'dot' => 'slate',
                    'code' => 'SEC',
                    'label' => $count.' section'.($count === 1 ? '' : 's'),
                    'tag' => null,
                ];
            }
            if (isset($decoded['exams']['total'])) {
                $count = (int) $decoded['exams']['total'];
                $published = (int) ($decoded['exams']['published'] ?? 0);
                $pills[] = [
                    'dot' => 'blue',
                    'code' => 'EXAM',
                    'label' => $count.' exam'.($count === 1 ? '' : 's'),
                    'tag' => $published.' live',
                ];
            }

            return $pills;
        }

        if ($toolName === 'students' && isset($decoded['students']) && is_array($decoded['students'])) {
            foreach (array_slice($decoded['students'], 0, 3) as $student) {
                if (! is_array($student) || empty($student['name'])) {
                    continue;
                }
                $section = is_array($student['sections'] ?? null) && ($student['sections'][0] ?? null)
                    ? (string) $student['sections'][0]
                    : 'STU';
                $pills[] = [
                    'dot' => 'violet',
                    'code' => Str::limit($sanitize($section), 14, ''),
                    'label' => Str::limit($sanitize((string) $student['name']), 32),
                    'tag' => isset($student['system_level']) ? ('Lv '.(int) $student['system_level']) : null,
                ];
            }

            return $pills;
        }

        if (($toolName === 'AssignmentsTool' || $toolName === 'assignments_admin') && array_is_list($decoded)) {
            foreach (array_slice($decoded, 0, 2) as $assignment) {
                if (! is_array($assignment) || empty($assignment['title'])) {
                    continue;
                }
                $pills[] = [
                    'dot' => ! empty($assignment['submitted']) ? 'emerald' : 'amber',
                    'code' => ! empty($assignment['course']) ? Str::limit($sanitize((string) $assignment['course']), 12, '') : null,
                    'label' => Str::limit($sanitize((string) $assignment['title']), 34),
                    'tag' => ! empty($assignment['submitted']) ? 'Submitted' : 'Pending',
                ];
            }

            return $pills;
        }

        if (($toolName === 'UpcomingExamsTool' || $toolName === 'exams_admin') && array_is_list($decoded)) {
            foreach (array_slice($decoded, 0, 2) as $exam) {
                if (! is_array($exam) || empty($exam['title'])) {
                    continue;
                }
                $pills[] = [
                    'dot' => 'blue',
                    'code' => ! empty($exam['section']) ? Str::limit($sanitize((string) $exam['section']), 14, '') : 'EXAM',
                    'label' => Str::limit($sanitize((string) $exam['title']), 34),
                    'tag' => ! empty($exam['status']) ? $sanitize((string) $exam['status']) : null,
                ];
            }

            return $pills;
        }

        if ($toolName === 'ProgressTool' && isset($decoded['system_level'])) {
            $pills[] = [
                'dot' => 'violet',
                'code' => 'LV '.(int) $decoded['system_level'],
                'label' => ((int) ($decoded['total_xp'] ?? 0)).' XP',
                'tag' => isset($decoded['streak_days']) ? ((int) $decoded['streak_days']).'d streak' : null,
            ];

            return $pills;
        }

        if ($toolName === 'UserInfoTool' && ! empty($decoded['name'])) {
            $pills[] = [
                'dot' => 'violet',
                'code' => 'LV '.(int) ($decoded['system_level'] ?? 1),
                'label' => Str::limit($sanitize((string) $decoded['name']), 28),
                'tag' => 'you',
            ];

            return $pills;
        }

        return [];
    }

    /**
     * @param  list<array{dot: string, code: ?string, label: string, tag: ?string}>  $base
     * @param  list<array{dot: string, code: ?string, label: string, tag: ?string}>  $extra
     * @return list<array{dot: string, code: ?string, label: string, tag: ?string}>
     */
    private static function mergePills(array $base, array $extra): array
    {
        if ($extra === []) {
            return $base;
        }

        $seen = [];
        $merged = [];

        foreach ([...$base, ...$extra] as $pill) {
            $key = ($pill['code'] ?? '').'|'.$pill['label'];
            if (isset($seen[$key])) {
                continue;
            }
            $seen[$key] = true;
            $merged[] = $pill;
        }

        return array_slice($merged, 0, 4);
    }

    private static function humanizeToolName(string $toolName): string
    {
        $clean = preg_replace('/Tool$/', '', $toolName) ?? $toolName;
        $words = str_replace('_', ' ', Str::snake($clean));

        return 'Checking '.trim($words);
    }
}
