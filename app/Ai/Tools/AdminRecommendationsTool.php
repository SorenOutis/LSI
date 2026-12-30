<?php

namespace App\Ai\Tools;

use App\Models\Course;
use App\Models\Exam;
use App\Models\ExamSubmission;
use App\Models\Grade;
use App\Models\SupportTicket;
use App\Support\WorkspaceContext;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Stringable;

class AdminRecommendationsTool implements Tool
{
    public function name(): string
    {
        return 'admin_recommendations';
    }

    public function description(): Stringable|string
    {
        return 'Analyze the active workspace and return prioritized, actionable recommendations for the teacher/admin (pending grading, draft or empty exams, open support tickets, low-scoring students, and courses missing lessons).';
    }

    public function handle(Request $request): Stringable|string
    {
        $admin = auth()->user();
        if (! $admin?->is_admin) {
            return 'Only admins can use this tool.';
        }

        $workspaceId = app(WorkspaceContext::class)->id();
        if (! $workspaceId) {
            return 'Error: no active workspace selected.';
        }

        $recommendations = [];

        // 1. Submissions waiting for grading or failed AI grading.
        $pendingGradingQuery = ExamSubmission::query()
            ->where(fn ($q) => $q
                ->whereIn('status', ['pending_ai', 'pending_review'])
                ->orWhere('grading_failed', true))
            ->whereHas('exam', fn ($q) => $q->where('workspace_id', $workspaceId));

        $pendingCount = (clone $pendingGradingQuery)->count();
        if ($pendingCount > 0) {
            $recommendations[] = [
                'priority' => 'high',
                'category' => 'grading',
                'title' => "{$pendingCount} exam submission".($pendingCount === 1 ? '' : 's').' waiting for review',
                'reason' => 'Students are waiting on grades or failed AI grading needs manual review.',
                'suggested_echo_prompt' => 'List all pending submissions waiting to be graded.',
            ];
        }

        // 2. Open support tickets in the workspace.
        $openTickets = SupportTicket::query()
            ->where('workspace_id', $workspaceId)
            ->whereIn('status', ['open', 'in_progress'])
            ->count();

        if ($openTickets > 0) {
            $recommendations[] = [
                'priority' => 'high',
                'category' => 'support',
                'title' => "{$openTickets} open support ticket".($openTickets === 1 ? '' : 's'),
                'reason' => 'Review and respond to student concerns in the support queue.',
                'suggested_echo_prompt' => 'Show me all open support tickets.',
            ];
        }

        // 3. Draft exams ready to review/publish or exams with no parts/questions.
        $draftExams = Exam::query()
            ->where('workspace_id', $workspaceId)
            ->where('status', 'draft')
            ->count();

        if ($draftExams > 0) {
            $recommendations[] = [
                'priority' => 'medium',
                'category' => 'exams',
                'title' => "{$draftExams} draft exam".($draftExams === 1 ? '' : 's').' unpublished',
                'reason' => 'Review questions and schedule dates before publishing to students.',
                'suggested_echo_prompt' => 'List my draft exams so I can review and publish them.',
            ];
        }

        // 4. Students with low recent recorded grade averages (< 70%) using float math.
        $lowScoringCount = Grade::query()
            ->selectRaw('user_id, AVG(score * 100.0 / NULLIF(max_score, 0)) as avg_pct')
            ->where('workspace_id', $workspaceId)
            ->whereNotNull('score')
            ->whereNotNull('max_score')
            ->where('max_score', '>', 0)
            ->groupBy('user_id')
            ->havingRaw('AVG(score * 100.0 / NULLIF(max_score, 0)) < 70')
            ->get()
            ->count();

        if ($lowScoringCount > 0) {
            $recommendations[] = [
                'priority' => 'medium',
                'category' => 'at_risk',
                'title' => "{$lowScoringCount} student".($lowScoringCount === 1 ? '' : 's').' averaging below 70%',
                'reason' => 'Consider posting a review deck, study guide, or checking in with these learners.',
                'suggested_echo_prompt' => 'Show me at-risk students and suggest follow-up steps.',
            ];
        }

        // 5. Published courses with no lessons yet.
        $emptyCourses = Course::query()
            ->where('workspace_id', $workspaceId)
            ->where('is_published', true)
            ->whereDoesntHave('modules.lessons')
            ->count();

        if ($emptyCourses > 0) {
            $recommendations[] = [
                'priority' => 'low',
                'category' => 'courses',
                'title' => "{$emptyCourses} published course".($emptyCourses === 1 ? '' : 's').' with no lessons yet',
                'reason' => 'Add modules and lessons so students see actionable course content.',
                'suggested_echo_prompt' => 'List published courses that have no lessons yet.',
            ];
        }

        $priorityOrder = ['high' => 0, 'medium' => 1, 'low' => 2];
        usort($recommendations, fn (array $a, array $b): int => ($priorityOrder[$a['priority']] ?? 3) <=> ($priorityOrder[$b['priority']] ?? 3));

        return json_encode([
            'summary' => count($recommendations) === 0
                ? 'Your workspace looks healthy — no urgent grading, support, or content gaps detected right now.'
                : 'Found '.count($recommendations).' prioritized workspace recommendation'.(count($recommendations) === 1 ? '' : 's').'.',
            'total_recommendations' => count($recommendations),
            'recommendations' => $recommendations,
        ]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [];
    }
}
