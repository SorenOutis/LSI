<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Announcement;
use App\Models\Assignment;
use App\Models\Course;
use App\Models\CourseCertificate;
use App\Models\EchoUnmatchedPrompt;
use App\Models\Exam;
use App\Models\ExamSubmission;
use App\Models\Grade;
use App\Models\LessonUserProgress;
use App\Models\Season;
use App\Models\User;
use App\Study\StudyOverviewService;
use App\Support\EchoIdentity;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Built-in, zero-API Echo assistant for students.
 *
 * Answers live LSI questions directly from the database and domain services
 * (XP, level, daily XP claims, leaderboard rank, courses, certificates,
 * flashcards, assignments, exams, grades, announcements, and study tips)
 * whenever no external AI provider API key is configured.
 */
class LocalEchoChatService
{
    public function __construct(
        private ?LeaderboardService $leaderboardService = null,
        private ?ClaimXpService $claimXpService = null,
        private ?StudyOverviewService $studyOverviewService = null,
    ) {
        $this->leaderboardService ??= app(LeaderboardService::class);
        $this->claimXpService ??= app(ClaimXpService::class);
        $this->studyOverviewService ??= app(StudyOverviewService::class);
    }

    /**
     * Produce a personalized, grounded Markdown reply for a student message.
     *
     * @param  array<int, array{role?: string, content?: string}>  $historyData
     */
    public function reply(string $message, array $historyData, User $user): string
    {
        return $this->replyWithReasoning($message, $historyData, $user)['reply'];
    }

    /**
     * Produce both the Markdown reply and a concise, authentic reasoning
     * summary for the expandable thought trace.
     *
     * @param  array<int, array{role?: string, content?: string}>  $historyData
     * @return array{reply: string, reasoning: string}
     */
    public function replyWithReasoning(string $message, array $historyData, User $user): array
    {
        $normalized = mb_strtolower(trim($message));
        $style = $this->responseStyle($user);
        $lastAssistant = $this->lastAssistantMessage($historyData);

        if ($this->isDailyXpFollowUp($normalized, $lastAssistant)) {
            return [
                'reasoning' => "Confirming your follow-up and checking today's daily XP reward eligibility...",
                'reply' => $this->handleClaimDailyXp($user, $style),
            ];
        }

        if ($this->isMoreDetailsFollowUp($normalized, $lastAssistant)) {
            return [
                'reasoning' => 'Reviewing the previous topic in this conversation to expand with more detail...',
                'reply' => $this->handleMoreDetailsFollowUp($user, $lastAssistant),
            ];
        }

        // Check admin-published custom replies first (after input safety guardrails)
        // so custom answers and keywords always override generic built-in intents.
        try {
            $customReply = EchoUnmatchedPrompt::findCustomReply($normalized, $user->current_workspace_id);
            if ($customReply !== null) {
                return [
                    'reasoning' => 'Checking saved LSI answers for your question...',
                    'reply' => $customReply,
                ];
            }
        } catch (\Throwable) {
            // Never let custom-reply lookup break a student chat reply.
        }

        $match = match (true) {
            $this->matchesModelDisclosure($normalized) => [
                'reasoning' => 'Checking Echo identity and disclosure guidelines before responding...',
                'reply' => $this->handleModelDisclosure(),
            ],
            $this->matchesEchoIdentity($normalized) => [
                'reasoning' => 'Checking Echo identity and creator details...',
                'reply' => $this->handleEchoIdentity($user),
            ],
            $this->matchesAboutStudent($normalized) => [
                'reasoning' => 'Looking up your profile, section enrollment, plan status, and current progress...',
                'reply' => $this->handleAboutStudent($user, $style),
            ],
            $this->matchesDailyActionPlan($normalized) => [
                'reasoning' => 'Checking daily XP eligibility, due flashcards, next published lesson, and pending assignments to build your plan...',
                'reply' => $this->handleDailyActionPlan($user, $style),
            ],
            $this->matchesWhatIsLsi($normalized) => [
                'reasoning' => 'Gathering a concise overview of Learning Systems Intelligence features...',
                'reply' => $this->handleWhatIsLsi(),
            ],
            $this->matchesXpFaq($normalized) => [
                'reasoning' => 'Checking your live Level, XP, and Points to explain how rewards work...',
                'reply' => $this->handleXpFaq($user, $style),
            ],
            $this->matchesProOrWatermarkFaq($normalized) => [
                'reasoning' => 'Checking your account access tier and certificate release rules...',
                'reply' => $this->handleProOrWatermarkFaq($user),
            ],
            $this->matchesJoinSectionFaq($normalized) => [
                'reasoning' => 'Checking how section enrollment and class codes work on LSI...',
                'reply' => $this->handleJoinSectionFaq(),
            ],
            $this->matchesSettingsFaq($normalized) => [
                'reasoning' => 'Gathering steps for updating your account, password, and theme preferences...',
                'reply' => $this->handleSettingsFaq(),
            ],
            $this->matchesSupportFaq($normalized) => [
                'reasoning' => 'Finding the best way to report an issue or contact support...',
                'reply' => $this->handleSupportFaq(),
            ],
            $this->matchesFeaturesOverviewFaq($normalized) => [
                'reasoning' => 'Putting together a quick guide for Games, Rewards Shop, and Community...',
                'reply' => $this->handleFeaturesOverviewFaq(),
            ],
            $this->matchesNavigationQuestion($normalized) => [
                'reasoning' => 'Finding the right LSI page link for your request...',
                'reply' => $this->handleNavigationQuestion($normalized),
            ],
            $this->matchesClaimDailyXp($normalized) => [
                'reasoning' => "Verifying today's daily XP claim status and processing your reward...",
                'reply' => $this->handleClaimDailyXp($user, $style),
            ],
            $this->matchesLeaderboard($normalized) => [
                'reasoning' => 'Looking up active season leaderboard standings and rank gap...',
                'reply' => $this->handleLeaderboard($user, $style),
            ],
            $this->matchesCertificates($normalized) => [
                'reasoning' => 'Checking your issued course certificates and release status...',
                'reply' => $this->handleCertificates($user, $style),
            ],
            $this->matchesXpAndProgress($normalized) => [
                'reasoning' => 'Checking live season XP, level, streak, badges, and daily reward eligibility...',
                'reply' => $this->handleXpAndProgress($user, $style),
            ],
            $this->matchesStudyHub($normalized) => [
                'reasoning' => 'Checking your Study Hub flashcards due today, new cards, and review progress...',
                'reply' => $this->handleStudyHub($user, $style),
            ],
            $this->matchesCoursesAndLessons($normalized) => [
                'reasoning' => 'Reviewing your enrolled courses and locating the next incomplete lesson...',
                'reply' => $this->handleCoursesAndLessons($user, $style),
            ],
            $this->matchesAssignments($normalized) => [
                'reasoning' => 'Looking up published assignments, due dates, and submission status for your sections...',
                'reply' => $this->handleAssignments($user, $style),
            ],
            $this->matchesExams($normalized) => [
                'reasoning' => 'Checking upcoming exam schedules and your recent exam results...',
                'reply' => $this->handleExams($user, $style),
            ],
            $this->matchesGrades($normalized) => [
                'reasoning' => 'Pulling your latest recorded grades and percentages...',
                'reply' => $this->handleGrades($user, $style),
            ],
            $this->matchesAnnouncements($normalized) => [
                'reasoning' => 'Checking active announcements for your sections...',
                'reply' => $this->handleAnnouncements($user, $style),
            ],
            $this->matchesStudyTips($normalized) => [
                'reasoning' => 'Checking your streak and due cards to tailor focused study tips...',
                'reply' => $this->handleStudyTips($user, $style),
            ],
            $this->matchesDirectHelp($normalized) => [
                'reasoning' => 'Preparing clear ways I can assist you right now...',
                'reply' => $this->handleDirectHelp($user),
            ],
            $this->matchesShortAcknowledgement($normalized) => [
                'reasoning' => 'Noting your reply and keeping the conversation ready for your next question...',
                'reply' => $this->handleShortAcknowledgement($user),
            ],
            $this->matchesThanks($normalized) => [
                'reasoning' => 'Wrapping up warmly with quick options for what to check next...',
                'reply' => $this->handleThanks($user),
            ],
            $this->matchesFarewell($normalized) => [
                'reasoning' => 'Sending a brief, encouraging sign-off...',
                'reply' => $this->handleFarewell($user),
            ],
            $this->matchesGreetingOrHelp($normalized) => [
                'reasoning' => 'Checking your live Level, XP, streak, and daily reward status for a personalized greeting...',
                'reply' => $this->handleGreeting($user, $style),
            ],
            default => null,
        };

        if ($match !== null) {
            return $match;
        }

        try {
            EchoUnmatchedPrompt::recordMiss($message, $user);
        } catch (\Throwable) {
            // Never let missed-prompt logging break a student chat reply.
        }

        return [
            'reasoning' => 'Checking academic scope guidelines and preparing helpful LSI suggestions...',
            'reply' => $this->handleFallback($user),
        ];
    }

    private function responseStyle(User $user): string
    {
        return in_array($user->ai_response_style, ['concise', 'balanced', 'detailed'], true)
            ? (string) $user->ai_response_style
            : 'balanced';
    }

    /**
     * @param  array<int, array{role?: string, content?: string}>  $historyData
     */
    private function lastAssistantMessage(array $historyData): string
    {
        for ($i = count($historyData) - 1; $i >= 0; $i--) {
            $entry = $historyData[$i] ?? null;
            if (is_array($entry) && ($entry['role'] ?? null) === 'assistant') {
                return (string) ($entry['content'] ?? '');
            }
        }

        return '';
    }

    private function firstName(User $user): string
    {
        $raw = trim((string) $user->name);
        if ($raw === '') {
            return 'there';
        }

        return Str::before($raw, ' ') ?: $raw;
    }

    private function formatXp(float|int $value): string
    {
        $float = (float) $value;

        return abs($float - round($float)) < 0.005
            ? number_format((int) round($float))
            : number_format($float, 2);
    }

    private function isDailyXpFollowUp(string $normalized, string $lastAssistant): bool
    {
        if ($lastAssistant === '') {
            return false;
        }

        $offeredClaim = str_contains(mb_strtolower($lastAssistant), 'claim your daily xp')
            || str_contains(mb_strtolower($lastAssistant), 'ready to claim');

        if (! $offeredClaim) {
            return false;
        }

        return (bool) preg_match('/^(yes|yeah|yep|yup|sure|ok|okay|please|go ahead|claim|claim it|collect it|sige|oo|yes please|claim daily xp)[!.?]*$/i', $normalized);
    }

    private function isMoreDetailsFollowUp(string $normalized, string $lastAssistant): bool
    {
        if ($lastAssistant === '') {
            return false;
        }

        return (bool) preg_match('/^(more|details|tell me more|show more|more info|elaborate|expand)[!.?]*$/i', $normalized);
    }

    private function handleMoreDetailsFollowUp(User $user, string $lastAssistant): string
    {
        $lower = mb_strtolower($lastAssistant);

        return match (true) {
            str_contains($lower, 'leaderboard') || str_contains($lower, 'ranked #') => $this->handleLeaderboard($user, 'detailed'),
            str_contains($lower, 'certificate') => $this->handleCertificates($user, 'detailed'),
            str_contains($lower, 'assignment') => $this->handleAssignments($user, 'detailed'),
            str_contains($lower, 'exam') => $this->handleExams($user, 'detailed'),
            str_contains($lower, 'grade') => $this->handleGrades($user, 'detailed'),
            str_contains($lower, 'flashcard') || str_contains($lower, 'study hub') => $this->handleStudyHub($user, 'detailed'),
            str_contains($lower, 'course') || str_contains($lower, 'lesson') => $this->handleCoursesAndLessons($user, 'detailed'),
            str_contains($lower, 'total xp') || str_contains($lower, 'system level') => $this->handleXpAndProgress($user, 'detailed'),
            default => $this->handleGreeting($user, 'detailed'),
        };
    }

    private function matchesModelDisclosure(string $normalized): bool
    {
        return (bool) preg_match('/\b(what\s+(?:ai\s+)?model|which\s+model|what\s+(?:api|llm|provider|engine|backend|tech|framework)|are\s+you\s+(?:chatgpt|gpt|openai|gemini|claude|anthropic|llama|groq|deepseek|mistral|ollama)|powered\s+by\s+what)\b/i', $normalized);
    }

    private function matchesEchoIdentity(string $normalized): bool
    {
        return (bool) preg_match('/\b(what(?:\'s|\s+is)\s+your\s+name|your\s+name\??|who\s+are\s+you|tell\s+me\s+about\s+yourself|who\s+(?:made|created|built|developed|owns?)\s+you|contact\s+(?:the\s+)?creator|reach\s+(?:the\s+)?creator|are\s+you\s+(?:a\s+bot|an?\s+ai|real|human))\b/i', $normalized);
    }

    private function matchesAboutStudent(string $normalized): bool
    {
        return (bool) preg_match('/\b(what(?:\'s|\s+is)\s+my\s+name|who\s+am\s+i|what(?:\'s|\s+is)\s+my\s+email|my\s+email|what\s+section\s+am\s+i|my\s+sections?|am\s+i\s+(?:a\s+)?pro|my\s+subscription|my\s+account|do\s+i\s+have\s+(?:lsi\s+)?pro)\b/i', $normalized);
    }

    private function matchesDailyActionPlan(string $normalized): bool
    {
        return (bool) preg_match('/\b(what\s+should\s+i\s+do\s+today|what(?:\'s|\s+is)\s+next|today(?:\'s)?\s+plan|daily\s+summary|what\s+do\s+i\s+have\s+today|agenda\s+today)\b/i', $normalized);
    }

    private function matchesWhatIsLsi(string $normalized): bool
    {
        return (bool) preg_match('/\b(what\s+is\s+(?:lsi|this\s+(?:app|site|platform|website))|how\s+does\s+lsi\s+work|about\s+lsi)\b/i', $normalized);
    }

    private function matchesXpFaq(string $normalized): bool
    {
        return (bool) preg_match('/\b(xp\s+(?:vs\.?|versus|and)\s+points?|difference\s+between\s+xp\s+and\s+points?|how\s+(?:does|do)\s+(?:xp|exp|leveling|levels?|streaks?)\s+work|how\s+(?:do|can)\s+i\s+(?:earn|get)\s+(?:more\s+)?xp|what\s+are\s+points\s+for|how\s+(?:do|can)\s+i\s+level\s+up)\b/i', $normalized);
    }

    private function matchesProOrWatermarkFaq(string $normalized): bool
    {
        return (bool) preg_match('/\b(what\s+is\s+(?:lsi\s+)?pro|how\s+(?:do|can)\s+i\s+unlock\s+(?:courses?|modules?)|why\s+is\s+there\s+a\s+watermark|how\s+(?:do|can)\s+i\s+get\s+(?:a\s+)?certificate|koamishin\s+watermark)\b/i', $normalized);
    }

    private function matchesJoinSectionFaq(string $normalized): bool
    {
        return (bool) preg_match('/\b(join\s+(?:a\s+)?section|join\s+(?:a\s+)?class|class\s+code|section\s+code|enroll\s+in\s+(?:a\s+)?section|how\s+do\s+i\s+join\s+(?:a\s+)?(?:class|section))\b/i', $normalized);
    }

    private function matchesSettingsFaq(string $normalized): bool
    {
        return (bool) preg_match('/\b(change\s+(?:my\s+)?password|reset\s+(?:my\s+)?password|dark\s+mode|light\s+mode|change\s+(?:the\s+)?theme|update\s+(?:my\s+)?profile|change\s+(?:my\s+)?avatar|change\s+(?:my\s+)?name|edit\s+profile)\b/i', $normalized);
    }

    private function matchesSupportFaq(string $normalized): bool
    {
        return (bool) preg_match('/\b(report\s+(?:a\s+)?bug|found\s+a\s+bug|\bbug\b|not\s+working|broken|contact\s+support|support\s+ticket|contact\s+(?:an?\s+)?admin|contact\s+(?:my\s+)?teacher|need\s+support|submit\s+(?:a\s+)?ticket)\b/i', $normalized);
    }

    private function matchesFeaturesOverviewFaq(string $normalized): bool
    {
        return (bool) preg_match('/\b(how\s+do\s+games\s+work|play\s+games|rewards?\s+shop|how\s+(?:do|can)\s+i\s+spend\s+points|what\s+is\s+community|use\s+my\s+points)\b/i', $normalized);
    }

    private function matchesDirectHelp(string $normalized): bool
    {
        return (bool) preg_match('/\b(can\s+you\s+help\s+me|help\s+me|i\s+need\s+help|i\s+have\s+a\s+question|i\'?m\s+confused|i\s+don\'?t\s+understand|\bstuck\b|need\s+assistance|assist\s+me|patulong|tulungan\s+mo\s+ako)\b/i', $normalized);
    }

    private function matchesNavigationQuestion(string $normalized): bool
    {
        return (bool) preg_match('/\bwhere\s+(?:is|can\s+i\s+find|do\s+i\s+find)\s+(?:the\s+)?(leaderboard|shop|rewards?|merch|games?|community|calendar|settings?|profile|library|activity\s+hub|grades?|study|certificates?|courses?)\b/i', $normalized);
    }

    private function matchesShortAcknowledgement(string $normalized): bool
    {
        return (bool) preg_match('/^(ok|okay|k|got\s+it|cool|nice|awesome|great|good|lol|haha|hehe|wow|alright|noted|sige|gege|bet|nice\s+one)[!.]*$/i', $normalized);
    }

    private function matchesClaimDailyXp(string $normalized): bool
    {
        return (bool) preg_match('/\b(claim|collect|get|grab|redeem)\b.*\b(daily\s*xp|xp|reward|bonus)\b/i', $normalized)
            || (bool) preg_match('/\b(daily\s+xp|daily\s+reward|daily\s+bonus)\b/i', $normalized)
            || (bool) preg_match('/^(claim|claim it|claim now)[!.?]*$/i', $normalized);
    }

    private function matchesLeaderboard(string $normalized): bool
    {
        return (bool) preg_match('/\b(leaderboard|leader\s*board|rank|ranking|rankings|standings?|top\s+students?|top\s+\d+|who(?:\'s|\s+is)\s+(?:#1|number\s*1|first|leading|on\s+top)|my\s+position|place\s+in\s+class)\b/i', $normalized);
    }

    private function matchesCertificates(string $normalized): bool
    {
        return (bool) preg_match('/\b(certificate|certificates|cert|certs|verify\s+certificate|download\s+certificate)\b/i', $normalized);
    }

    private function matchesXpAndProgress(string $normalized): bool
    {
        return (bool) preg_match('/\b(xp|exp|experience|level|level\s*up|points?|streak|badges?|achievements?|progress|stats?|profile|how\s+to\s+earn\s+xp|how\s+do\s+i\s+earn\s+xp)\b/i', $normalized);
    }

    private function matchesStudyHub(string $normalized): bool
    {
        return (bool) preg_match('/\b(flashcards?|decks?|spaced\s+repetition|due\s+cards?|reviews?|daily\s+goal|study\s+hub|practice)\b/i', $normalized);
    }

    private function matchesCoursesAndLessons(string $normalized): bool
    {
        return (bool) preg_match('/\b(courses?|lessons?|modules?|continue\s+learning|next\s+lesson|what\s+should\s+i\s+(?:study|learn)|my\s+classes|subjects?)\b/i', $normalized);
    }

    private function matchesAssignments(string $normalized): bool
    {
        return (bool) preg_match('/\b(assignments?|homework|deadlines?|due\s+dates?|tasks?|what\'?s\s+due|pending\s+work)\b/i', $normalized);
    }

    private function matchesExams(string $normalized): bool
    {
        return (bool) preg_match('/\b(exams?|quizzes?|quiz|tests?|exam\s+scores?|exam\s+results?|upcoming\s+exams?|midterm|finals?)\b/i', $normalized);
    }

    private function matchesGrades(string $normalized): bool
    {
        return (bool) preg_match('/\b(grades?|gpa|report\s+card|my\s+scores?|academic\s+standing)\b/i', $normalized);
    }

    private function matchesAnnouncements(string $normalized): bool
    {
        return (bool) preg_match('/\b(announcements?|news|updates?|notices?|bulletins?)\b/i', $normalized);
    }

    private function matchesStudyTips(string $normalized): bool
    {
        return (bool) preg_match('/\b(study\s+tips?|how\s+to\s+study|motivate|motivation|tired|stressed|burnout|focus|time\s+management|pomodoro|procrastinat\w*)\b/i', $normalized);
    }

    private function matchesThanks(string $normalized): bool
    {
        return (bool) preg_match('/\b(thanks|thank\s+you|ty|tysm|salamat|appreciate\s+it)\b/i', $normalized);
    }

    private function matchesFarewell(string $normalized): bool
    {
        return (bool) preg_match('/\b(bye|goodbye|see\s+you|gtg|good\s*night|paalam)\b/i', $normalized);
    }

    private function matchesGreetingOrHelp(string $normalized): bool
    {
        return (bool) preg_match('/\b(hi|hello|hey|yo|sup|kumusta|kamusta|good\s+(?:morning|afternoon|evening)|how\s+are\s+you|what\s+can\s+you\s+do|help|menu|options|commands)\b/i', $normalized);
    }

    private function handleModelDisclosure(): string
    {
        return "I'm not able to share details about the technology or setup behind me — I'm **Echo**, the learning assistant for **Learning Systems Intelligence**. How can I help with your courses, XP, or studies today?";
    }

    private function handleEchoIdentity(User $user): string
    {
        $answer = EchoIdentity::sampleAnswer();

        return "{$answer}\n\nI'm here to help you stay on top of your **XP & level, leaderboard rank, courses, flashcards, assignments, exams, grades, and certificates**. What would you like to check, {$this->firstName($user)}?\n\n[Go to Dashboard](/dashboard) [Open Study Hub](/study)";
    }

    private function handleAboutStudent(User $user, string $style): string
    {
        $sections = $user->sections()->pluck('sections.name')->all();
        $sectionLabel = $sections !== [] ? implode(', ', $sections) : 'Self-study learner (no section yet)';
        $planLabel = $user->has_paid_course_access ? 'LSI Pro ✨' : 'Standard';
        $progress = $user->activeSeasonProgress();
        $level = (int) ($progress?->level ?? 1);
        $xp = $this->formatXp($progress?->exp ?? 0);
        $streak = (int) ($user->current_streak ?? 0);

        if ($style === 'concise') {
            return "You're **{$user->name}** (`{$user->email}`) · **{$sectionLabel}** · Plan: **{$planLabel}** · Level {$level} ({$xp} XP, {$streak}-day streak).";
        }

        return "Here's your account snapshot:\n\n"
            ."- **Name:** {$user->name}\n"
            ."- **Email:** {$user->email}\n"
            ."- **Section:** {$sectionLabel}\n"
            ."- **Plan:** {$planLabel}\n"
            ."- **Progress:** Level {$level} · {$xp} XP · {$streak}-day streak\n\n"
            .'[Open Profile & Settings](/settings/profile)';
    }

    private function handleDailyActionPlan(User $user, string $style): string
    {
        $steps = [];

        if ($this->claimXpService->isEnabled() && $this->claimXpService->canClaim($user)) {
            $claimAmount = $this->claimXpService->claimAmount($user);
            $steps[] = "**Claim your daily XP** (+{$claimAmount} XP ready) — reply **yes** and I'll claim it for you now!";
        }

        $overview = $this->studyOverviewService->forUser($user, CarbonImmutable::now());
        $due = (int) ($overview['due'] ?? 0);
        if ($due > 0) {
            $steps[] = "**Review {$due} due flashcard(s)** to keep your memory sharp. [Open Study Hub](/study)";
        }

        $nextLesson = null;
        $courses = $user->courses()
            ->with([
                'modules' => fn ($query) => $query->orderBy('sort_order'),
                'modules.lessons' => fn ($query) => $query->when(! $user->is_admin, fn ($q) => $q->published())->orderBy('sort_order'),
            ])
            ->get()
            ->filter(fn (Course $course): bool => $course->isVisibleTo($user));

        foreach ($courses as $course) {
            $lessons = $course->modules->flatMap->lessons->values();
            $completedIds = LessonUserProgress::query()
                ->where('user_id', $user->id)
                ->whereIn('lesson_id', $lessons->pluck('id'))
                ->where('completed', true)
                ->pluck('lesson_id');
            $next = $lessons->first(fn ($lesson): bool => ! $completedIds->contains($lesson->id));
            if ($next) {
                $nextLesson = "**{$next->title}** in *{$course->name}*";
                break;
            }
        }

        if ($nextLesson) {
            $steps[] = "Continue your next lesson: {$nextLesson}. [Go to Dashboard](/dashboard)";
        }

        $sectionIds = $user->sections()->pluck('sections.id');
        $interactedIds = $user->assignments()->wherePivot('submitted', true)->pluck('assignments.id');
        $pendingAssignments = Assignment::query()
            ->visibleToStudents()
            ->where(fn ($query) => $query
                ->whereHas('sections', fn ($sections) => $sections->whereIn('sections.id', $sectionIds)))
            ->whereNotIn('id', $interactedIds)
            ->count();

        if ($pendingAssignments > 0) {
            $steps[] = "Check your **{$pendingAssignments} pending assignment(s)** before they're due.";
        }

        if ($steps === []) {
            return "You're all caught up today, {$this->firstName($user)}! 🎉\n\nPractice extra flashcards, explore a new course, or check your **leaderboard rank**.\n\n[Open Study Hub](/study) [Go to Dashboard](/dashboard)";
        }

        $numbered = collect($steps)
            ->values()
            ->map(fn (string $line, int $idx): string => ($idx + 1).". {$line}")
            ->implode("\n");

        return $style === 'concise'
            ? "**Today's checklist:**\n{$numbered}"
            : "Here's your recommended plan for today, {$this->firstName($user)}:\n\n{$numbered}";
    }

    private function handleWhatIsLsi(): string
    {
        return "**Learning Systems Intelligence (LSI)** is an interactive academic and gamified learning platform. You can take structured courses and lessons, practice spaced-repetition flashcards, complete exams and assignments, track your grades, earn XP, badges, and certificates, and climb section leaderboards!\n\n[Go to Dashboard](/dashboard) [Open Study Hub](/study)";
    }

    private function handleXpFaq(User $user, string $style): string
    {
        $progress = $user->activeSeasonProgress();
        $level = (int) ($progress?->level ?? 1);
        $xp = $this->formatXp($progress?->exp ?? 0);
        $points = $this->formatXp($progress?->points ?? 0);

        $body = "**How XP, Points, Levels & Streaks work on LSI:**\n\n"
            ."- **XP (Experience Points):** Measures your learning progress and raises your **LSI System Level** (currently Level {$level}, {$xp} XP). XP **never** decreases when you redeem rewards.\n"
            ."- **Points:** Spendable currency you can use in the Rewards Shop (currently {$points} pts). Spending points never lowers your XP or level.\n"
            ."- **Ways to earn XP:** Complete course lessons, review flashcards (1 XP/card, up to 40/day), run practice drills (10 XP each, up to 2/day), finish exams/assignments, and claim your **daily XP** every day.\n"
            ."- **Streaks:** Consecutive days of active learning add up to **+4 bonus XP** on your daily claim.\n\n"
            .'[Open Study Hub](/study) [Open Rewards Shop](/shop)';

        return $style === 'concise'
            ? "**XP** raises your Level (never spent); **Points** are spent in the Shop. Earn XP via daily claim, flashcards, lessons, assignments, and exams.\n\n[Open Study Hub](/study)"
            : $body;
    }

    private function handleProOrWatermarkFaq(User $user): string
    {
        if ($user->has_paid_course_access) {
            return "You already have **LSI Pro** ✨ — all courses, modules, and clean certificate downloads are unlocked for your account!\n\n[Open Certificates](/study/certificates)";
        }

        return "**Courses, LSI Pro & Certificates:**\n\n"
            ."- **Self-study guests:** Upgrade to **LSI Pro** from any locked course module to unlock all courses, modules, the **PRO** badge, and clean certificate downloads.\n"
            ."- **Section students:** You have full access to your assigned courses. When you finish a course, your certificate preview displays a protective watermark until the certificate release fee is completed.\n\n"
            .'[Open Certificates](/study/certificates)';
    }

    private function handleNavigationQuestion(string $normalized): string
    {
        $map = [
            'leaderboard' => ['Leaderboard', '/dashboard'],
            'shop' => ['Rewards Shop', '/shop'],
            'reward' => ['Rewards Shop', '/shop'],
            'merch' => ['Rewards Shop', '/shop'],
            'game' => ['Games', '/games'],
            'community' => ['Community', '/community'],
            'calendar' => ['Calendar', '/calendar'],
            'setting' => ['Profile & Settings', '/settings/profile'],
            'profile' => ['Profile & Settings', '/settings/profile'],
            'library' => ['Library Hub', '/library'],
            'activity' => ['Activity Hub', '/activities'],
            'grade' => ['Grades', '/grades'],
            'study' => ['Study Hub', '/study'],
            'certificate' => ['Certificates', '/study/certificates'],
            'course' => ['Courses', '/courses'],
        ];

        foreach ($map as $keyword => [$label, $path]) {
            if (str_contains($normalized, $keyword)) {
                $note = $keyword === 'leaderboard'
                    ? ' (scroll to the Leaderboard card)'
                    : '';

                return "Right this way — open **{$label}**{$note}:\n\n[Open {$label}]({$path})";
            }
        }

        return "Jump straight to any page below:\n\n[Go to Dashboard](/dashboard) [Open Study Hub](/study) [Browse Courses](/courses) [Open Grades](/grades) [Open Community](/community) [Open Rewards Shop](/shop) [Open Profile & Settings](/settings/profile)";
    }

    private function handleShortAcknowledgement(User $user): string
    {
        return "Sounds good, {$this->firstName($user)}! Let me know whenever you want to check your XP, leaderboard, courses, flashcards, assignments, or exams.";
    }

    private function handleDirectHelp(User $user): string
    {
        return "Of course, {$this->firstName($user)}! I'm right here to help. Tell me what you need — for example:\n\n"
            ."- \"**What should I do today?**\" for a quick checklist\n"
            ."- \"**What is my XP and level?**\" or \"**Claim my daily XP**\"\n"
            ."- \"**Where am I on the leaderboard?**\"\n"
            ."- \"**Show my assignments**\", \"**Upcoming exams**\", or \"**My grades**\"\n"
            ."- \"**My certificates**\" or \"**How do I join a section?**\"\n\n"
            .'[Go to Dashboard](/dashboard) [Open Study Hub](/study) [Browse Courses](/courses)';
    }

    private function handleJoinSectionFaq(): string
    {
        return "**How to join a class section:**\n\n"
            ."1. Go to your **Dashboard** and click **+ Join Section**.\n"
            ."2. Enter the **section / class code** shared by your teacher or instructor.\n"
            ."3. Once joined, your assigned courses, assignments, exams, and section leaderboard will appear automatically!\n\n"
            .'[Go to Dashboard](/dashboard)';
    }

    private function handleSettingsFaq(): string
    {
        return "**Profile, Password & Theme Settings:**\n\n"
            ."- Update your **name, avatar, or password** from **Profile & Settings**.\n"
            ."- Toggle **light / dark mode** anytime using the moon/sun button in the top bar.\n\n"
            .'[Open Profile & Settings](/settings/profile)';
    }

    private function handleSupportFaq(): string
    {
        return "Sorry you ran into an issue! You can report a bug, request help with your account, or message the platform team directly through **Support**.\n\n[Open Support](/support) [Go to Dashboard](/dashboard)";
    }

    private function handleFeaturesOverviewFaq(): string
    {
        return "**Explore more on LSI:**\n\n"
            ."- **Games:** Play interactive learning games to reinforce what you study.\n"
            ."- **Rewards Shop:** Redeem your earned **Points** without reducing your XP or level.\n"
            ."- **Community:** Connect with fellow learners and see campus highlights.\n\n"
            .'[Open Games](/games) [Open Rewards Shop](/shop) [Open Community](/community)';
    }

    private function handleClaimDailyXp(User $user, string $style): string
    {
        if (! $this->claimXpService->isEnabled()) {
            return "The **daily XP claim** feature is currently turned off by your administrators. You can still earn XP by completing lessons, reviewing flashcards, and finishing assignments or exams!\n\n[Open Study Hub](/study)";
        }

        if (! $this->claimXpService->canClaim($user)) {
            $nextClaim = $this->claimXpService->nextClaimAt($user)?->diffForHumans() ?? 'tomorrow';
            $progress = $user->activeSeasonProgress();
            $totalXp = $this->formatXp($progress?->exp ?? 0);

            return $style === 'concise'
                ? "You've already claimed today's daily XP! Next claim: **{$nextClaim}** (Total XP: **{$totalXp}**)."
                : "You've already claimed today's daily XP reward, {$this->firstName($user)}! 🎉\n\n- **Total XP:** {$totalXp}\n- **Current Streak:** ".((int) ($user->current_streak ?? 0))." day(s)\n- **Next claim available:** {$nextClaim}\n\nWant more XP today? Review your flashcards or continue your next lesson.\n\n[Open Study Hub](/study) [Go to Dashboard](/dashboard)";
        }

        $result = $this->claimXpService->claim($user);
        $amount = (int) ($result['amount'] ?? 0);
        $totalXp = $this->formatXp($result['total_xp'] ?? 0);
        $streak = (int) ($result['streak'] ?? ($user->current_streak ?? 0));

        if ($style === 'concise') {
            return "Daily XP claimed: **+{$amount} XP**! Total XP: **{$totalXp}** · Streak: **{$streak} day(s)**.";
        }

        return "Done! I claimed your daily XP reward, {$this->firstName($user)}! 🎉\n\n"
            ."- **Earned:** +{$amount} XP\n"
            ."- **Total XP:** {$totalXp}\n"
            ."- **Current Streak:** {$streak} day(s)\n\n"
            ."Come back tomorrow to keep your streak bonus growing. Want to check your **leaderboard rank** next?\n\n"
            .'[Open Leaderboard](/dashboard) [Open Study Hub](/study)';
    }

    private function handleLeaderboard(User $user, string $style): string
    {
        $season = Season::current();
        if (! $season) {
            return "There is no active season right now, so leaderboard standings are currently unavailable.\n\n[Go to Dashboard](/dashboard) [Open Study Hub](/study)";
        }

        $boards = $this->leaderboardService->forViewer($user, $season);
        if ($boards === []) {
            return "There are no leaderboard standings available for you yet in **{$season->name}**. Join a section or earn some XP through lessons and flashcards to appear on the board!\n\n[Go to Dashboard](/dashboard) [Open Study Hub](/study)";
        }

        $boardLimit = $style === 'detailed' ? count($boards) : 2;
        $leaderLimit = $style === 'concise' ? 3 : 5;
        $sections = [];

        foreach (array_slice($boards, 0, $boardLimit) as $board) {
            $boardName = (string) ($board['sectionName'] ?? 'Leaderboard');
            $users = $board['users'] instanceof Collection
                ? $board['users']
                : collect($board['users'] ?? []);
            $userRank = (int) ($board['userRank'] ?? 0);
            $totalPlayers = (int) ($board['totalPlayers'] ?? $users->count());

            $rankLine = $userRank > 0
                ? "You're ranked **#{$userRank}** of **{$totalPlayers}**."
                : "There are **{$totalPlayers}** learner(s) on this board.";

            $viewerIndex = $users->search(fn (array $entry): bool => (bool) ($entry['isCurrentUser'] ?? false));
            if ($viewerIndex !== false && $viewerIndex > 0) {
                $viewerXp = (float) ($users[$viewerIndex]['xp'] ?? 0);
                $aheadXp = (float) ($users[$viewerIndex - 1]['xp'] ?? 0);
                $gap = max(0.0, round($aheadXp - $viewerXp, 2));
                $rankLine .= " You need **{$this->formatXp($gap)} XP** to match #".($viewerIndex).'.';
            } elseif ($userRank === 1 && $totalPlayers > 1) {
                $rankLine .= " You're leading the board! 🏆";
            }

            $lines = ["**{$boardName}** ({$season->name}) — {$rankLine}"];

            if ($users->isNotEmpty()) {
                $lines[] = '';
                foreach ($users->take($leaderLimit)->values() as $idx => $entry) {
                    $isBlurred = (bool) ($entry['blurred'] ?? false);
                    $isCurrent = (bool) ($entry['isCurrentUser'] ?? false);
                    $displayName = ($isBlurred && ! $isCurrent)
                        ? 'Hidden Learner'
                        : (string) ($entry['name'] ?? 'Learner');
                    $tag = $isCurrent ? ' *(you)*' : '';
                    $xp = $this->formatXp((float) ($entry['xp'] ?? 0));
                    $level = (int) ($entry['level'] ?? 1);
                    $lines[] = ($idx + 1).". **{$displayName}**{$tag} — {$xp} XP · Level {$level}";
                }
            }

            $sections[] = implode("\n", $lines);
        }

        $body = implode("\n\n", $sections);

        return $style === 'concise'
            ? $body
            : "Here are your live leaderboard standings:\n\n{$body}\n\nKeep climbing by claiming your daily XP, reviewing flashcards, or finishing lessons!\n\n[Open Study Hub](/study) [Open Leaderboard](/dashboard)";
    }

    private function handleXpAndProgress(User $user, string $style): string
    {
        $progress = $user->activeSeasonProgress();
        $totalXp = $this->formatXp($progress?->exp ?? 0);
        $level = (int) ($progress?->level ?? 1);
        $points = $this->formatXp($progress?->points ?? 0);
        $streak = (int) ($user->current_streak ?? 0);
        $badges = $user->badges()->latest('badge_user.created_at')->limit(5)->pluck('badges.name')->all();
        $sections = $user->sections()->pluck('sections.name')->all();
        $canClaim = $this->claimXpService->isEnabled() && $this->claimXpService->canClaim($user);
        $claimAmount = $canClaim ? $this->claimXpService->claimAmount($user) : 0;

        if ($style === 'concise') {
            $claimNote = $canClaim ? " · Daily XP ready to claim (+{$claimAmount} XP) — reply **claim it**!" : '';

            return "You're **Level {$level}** · **{$totalXp} XP** · **{$points} pts** · **{$streak}-day streak**{$claimNote}";
        }

        $lines = [
            "Here's your live LSI progress, {$this->firstName($user)}:",
            '',
            "- **LSI System Level:** Level {$level}",
            "- **Total XP:** {$totalXp} XP",
            "- **Points:** {$points}",
            "- **Current Streak:** {$streak} day(s)",
        ];

        if ($sections !== []) {
            $lines[] = '- **Sections:** '.implode(', ', $sections);
        }

        if ($badges !== []) {
            $lines[] = '- **Recent Badges:** '.implode(', ', $badges);
        }

        if ($canClaim) {
            $lines[] = '';
            $lines[] = "✨ Your daily XP reward (**+{$claimAmount} XP**) is ready to claim! Would you like me to **claim your daily XP** now? Just reply **yes**.";
            $lines[] = '';
            $lines[] = '[Go to Dashboard](/dashboard) [Open Study Hub](/study)';
        } elseif ($style === 'detailed') {
            $lines[] = '';
            $lines[] = '**Ways to earn more XP:**';
            $lines[] = '- Review flashcards and complete daily goals in Study Hub';
            $lines[] = '- Finish course lessons and modules from your Dashboard';
            $lines[] = '- Submit assignments and complete exams on time';
            $lines[] = '- Check in daily to grow your streak bonus (up to +4 bonus XP/day)';
            $lines[] = '';
            $lines[] = '[Open Study Hub](/study) [Go to Dashboard](/dashboard)';
        } else {
            $lines[] = '';
            $lines[] = '[Go to Dashboard](/dashboard) [Open Study Hub](/study)';
        }

        return implode("\n", $lines);
    }

    private function handleCertificates(User $user, string $style): string
    {
        $certificates = CourseCertificate::query()
            ->withoutGlobalScope('workspace')
            ->with('course:id,name')
            ->where('user_id', $user->id)
            ->latest('issued_at')
            ->limit(10)
            ->get();

        if ($certificates->isEmpty()) {
            return "You haven't earned any course certificates yet, {$this->firstName($user)}.\n\nComplete all lessons in a course to unlock your official **Certificate of Completion**.\n\n[Open Certificates](/study/certificates) [Browse Courses](/courses)";
        }

        $lines = ["You have **{$certificates->count()}** certificate(s):"];
        $lines[] = '';

        foreach ($certificates as $cert) {
            $courseName = $cert->course?->name ?? 'Course';
            $released = $cert->isReleasedFor($user);
            $status = $released ? 'Released — ready to download' : 'Preview ready (watermarked until released)';
            $issued = $cert->issued_at?->format('M d, Y') ?? 'Issued';
            $lines[] = $style === 'concise'
                ? "- **{$courseName}** (`{$cert->certificate_code}`) — {$status}"
                : "- **{$courseName}** — Code `{$cert->certificate_code}` · Issued {$issued} · *{$status}*";
        }

        $lines[] = '';
        $lines[] = '[Open Certificates](/study/certificates)';

        return implode("\n", $lines);
    }

    private function handleStudyHub(User $user, string $style): string
    {
        $overview = $this->studyOverviewService->forUser($user, CarbonImmutable::now());
        $due = (int) ($overview['due'] ?? 0);
        $new = (int) ($overview['new'] ?? 0);
        $reviewsToday = (int) ($overview['reviews_today'] ?? 0);
        $xpToday = (int) ($overview['xp_today'] ?? 0);
        $practiceToday = (int) ($overview['practice_today'] ?? 0);

        if ($style === 'concise') {
            return "**Study Hub:** {$due} due · {$new} new · {$reviewsToday} reviewed today · +{$xpToday} study XP.\n\n[Open Study Hub](/study)";
        }

        $lines = [
            "Here's your **Study Hub** snapshot for today:",
            '',
            "- **Cards due today:** {$due}",
            "- **New cards available:** {$new}",
            "- **Reviews completed today:** {$reviewsToday}",
            "- **Practice sessions today:** {$practiceToday}",
            "- **Study XP earned today:** +{$xpToday} XP",
        ];

        $decks = collect($overview['decks'] ?? [])
            ->filter(fn (array $deck): bool => ((int) ($deck['due'] ?? 0) + (int) ($deck['new'] ?? 0)) > 0)
            ->take($style === 'detailed' ? 6 : 3);

        if ($decks->isNotEmpty()) {
            $lines[] = '';
            $lines[] = '**Suggested decks right now:**';
            foreach ($decks as $deck) {
                $lines[] = '- **'.($deck['title'] ?? 'Deck').'** — '.((int) ($deck['due'] ?? 0)).' due, '.((int) ($deck['new'] ?? 0)).' new';
            }
        }

        $lines[] = '';
        $lines[] = '[Open Study Hub](/study)';

        return implode("\n", $lines);
    }

    private function handleCoursesAndLessons(User $user, string $style): string
    {
        $courses = $user->courses()
            ->with([
                'modules' => fn ($query) => $query->orderBy('sort_order'),
                'modules.lessons' => fn ($query) => $query->when(! $user->is_admin, fn ($q) => $q->published())->orderBy('sort_order'),
            ])
            ->get()
            ->filter(fn (Course $course): bool => $course->isVisibleTo($user))
            ->values();

        if ($courses->isEmpty()) {
            return "You aren't enrolled in any courses yet, {$this->firstName($user)}. Explore available courses to start learning!\n\n[Browse Courses](/courses) [Go to Dashboard](/dashboard)";
        }

        $lines = ["Here's your course progress:"];
        $lines[] = '';

        $limit = $style === 'detailed' ? $courses->count() : 5;
        foreach ($courses->take($limit) as $course) {
            $lessons = $course->modules->flatMap->lessons->values();
            $completedIds = LessonUserProgress::query()
                ->where('user_id', $user->id)
                ->whereIn('lesson_id', $lessons->pluck('id'))
                ->where('completed', true)
                ->pluck('lesson_id');

            $totalCount = $lessons->count();
            $doneCount = $completedIds->count();
            $next = $lessons->first(fn ($lesson): bool => ! $completedIds->contains($lesson->id));

            if ($totalCount === 0) {
                $lines[] = "- **{$course->name}** — No published lessons yet";
            } elseif ($next) {
                $lines[] = "- **{$course->name}** — {$doneCount}/{$totalCount} lessons done · Next: *{$next->title}*";
            } else {
                $lines[] = "- **{$course->name}** — {$doneCount}/{$totalCount} lessons done · Completed! ✅";
            }
        }

        $lines[] = '';
        $lines[] = '[Go to Dashboard](/dashboard) [Browse Courses](/courses)';

        return implode("\n", $lines);
    }

    private function handleAssignments(User $user, string $style): string
    {
        $interacted = $user->assignments()->get()->keyBy('id');
        $sectionIds = $user->sections()->pluck('sections.id');

        $assignments = Assignment::query()
            ->visibleToStudents()
            ->with('course:id,name')
            ->where(fn ($query) => $query
                ->whereHas('sections', fn ($sections) => $sections->whereIn('sections.id', $sectionIds))
                ->orWhereIn('id', $interacted->keys()))
            ->orderByRaw('due_date IS NULL')
            ->orderBy('due_date')
            ->limit($style === 'detailed' ? 15 : 8)
            ->get();

        if ($assignments->isEmpty()) {
            return "You don't have any assignments right now, {$this->firstName($user)}! Good time to review flashcards or work ahead on your courses.\n\n[Open Study Hub](/study) [Go to Dashboard](/dashboard)";
        }

        $lines = ["Here are your assignments ({$assignments->count()}):"];
        $lines[] = '';

        foreach ($assignments as $assignment) {
            $pivot = $interacted->get($assignment->id)?->pivot;
            $submitted = (bool) ($pivot?->submitted ?? false);
            $status = $submitted ? 'Submitted ✅' : 'Pending';
            $due = $assignment->due_date?->format('M d, Y g:i A') ?? 'No due date';
            $course = $assignment->course?->name ? " ({$assignment->course->name})" : '';
            $lines[] = "- **{$assignment->title}**{$course} — {$status} · Due: {$due}";
        }

        $lines[] = '';
        $lines[] = '[Open Activity Hub](/activities) [Go to Dashboard](/dashboard)';

        return implode("\n", $lines);
    }

    private function handleExams(User $user, string $style): string
    {
        $sectionIds = $user->sections()->pluck('sections.id');

        $upcoming = Exam::query()
            ->notBlockedBy($user)
            ->where('status', '!=', 'draft')
            ->where(fn ($query) => $query->whereNull('section_id')->orWhereIn('section_id', $sectionIds))
            ->where('exam_date', '>=', now()->subDay())
            ->orderBy('exam_date')
            ->limit($style === 'detailed' ? 10 : 5)
            ->get();

        $recentSubmissions = ExamSubmission::query()
            ->with('exam:id,title')
            ->where('user_id', $user->id)
            ->latest('updated_at')
            ->limit(5)
            ->get();

        if ($upcoming->isEmpty() && $recentSubmissions->isEmpty()) {
            return "You have no upcoming exams or recent exam submissions right now, {$this->firstName($user)}.\n\n[Open Activity Hub](/activities) [Open Study Hub](/study)";
        }

        $lines = [];

        if ($upcoming->isNotEmpty()) {
            $lines[] = '**Upcoming exams:**';
            foreach ($upcoming as $exam) {
                $when = $exam->exam_date?->format('M d, Y g:i A') ?? 'TBA';
                $lines[] = "- **{$exam->title}** — {$when} · {$exam->duration_minutes} min";
            }
        } else {
            $lines[] = 'No upcoming exams scheduled right now.';
        }

        if ($recentSubmissions->isNotEmpty()) {
            $lines[] = '';
            $lines[] = '**Recent exam results:**';
            foreach ($recentSubmissions as $submission) {
                $title = $submission->exam?->title ?? 'Exam';
                $score = $submission->score !== null ? $this->formatXp((float) $submission->score) : 'Pending';
                $lines[] = "- **{$title}** — Score: {$score} ({$submission->status})";
            }
        }

        $lines[] = '';
        $lines[] = '[Open Activity Hub](/activities) [Open Study Hub](/study)';

        return implode("\n", $lines);
    }

    private function handleGrades(User $user, string $style): string
    {
        $grades = Grade::query()
            ->with('section:id,name')
            ->where('user_id', $user->id)
            ->latest('updated_at')
            ->limit($style === 'detailed' ? 20 : 8)
            ->get();

        if ($grades->isEmpty()) {
            return "You don't have any recorded grades yet, {$this->firstName($user)}. Once your instructor posts scores, you'll be able to check them right here or on your Grades page.\n\n[Open Grades](/grades) [Go to Dashboard](/dashboard)";
        }

        $lines = ['Here are your recent recorded grades:'];
        $lines[] = '';

        foreach ($grades as $grade) {
            $score = $this->formatXp((float) $grade->score);
            $max = $this->formatXp((float) $grade->max_score);
            $pct = $grade->percentage !== null ? " ({$grade->percentage}%)" : '';
            $period = $grade->period ? " · {$grade->period}" : '';
            $lines[] = "- **{$grade->subject}**{$period} — {$score} / {$max}{$pct}";
        }

        $lines[] = '';
        $lines[] = '[Open Grades](/grades) [Go to Dashboard](/dashboard)';

        return implode("\n", $lines);
    }

    private function handleAnnouncements(User $user, string $style): string
    {
        $sectionIds = $user->sections()->pluck('sections.id');

        $announcements = Announcement::query()
            ->where('is_active', true)
            ->where(fn ($query) => $query
                ->whereNull('section_id')
                ->orWhereIn('section_id', $sectionIds))
            ->latest()
            ->limit($style === 'detailed' ? 8 : 5)
            ->get(['title', 'description', 'created_at']);

        if ($announcements->isEmpty()) {
            return "There are no active school announcements right now. Check back later!\n\n[Go to Dashboard](/dashboard) [Open Community](/community)";
        }

        $lines = ['**Latest announcements:**'];
        $lines[] = '';

        foreach ($announcements as $item) {
            $posted = $item->created_at?->diffForHumans() ?? 'recently';
            $snippet = $item->description ? ' — '.Str::limit(trim((string) $item->description), $style === 'concise' ? 60 : 120) : '';
            $lines[] = "- **{$item->title}** (*{$posted}*){$snippet}";
        }

        $lines[] = '';
        $lines[] = '[Go to Dashboard](/dashboard) [Open Community](/community)';

        return implode("\n", $lines);
    }

    private function handleStudyTips(User $user, string $style): string
    {
        $streak = (int) ($user->current_streak ?? 0);
        $overview = $this->studyOverviewService->forUser($user, CarbonImmutable::now());
        $due = (int) ($overview['due'] ?? 0);

        $opening = $streak > 0
            ? "You're already on a **{$streak}-day streak**, {$this->firstName($user)} — that consistency matters more than marathon cramming!"
            : "You've got this, {$this->firstName($user)}! Small focused sessions beat long stressful cramming every time.";

        if ($style === 'concise') {
            return "{$opening} Try **25 min focus / 5 min break (Pomodoro)**, active recall ({$due} cards due), and pick just **one lesson** to finish today.\n\n[Open Study Hub](/study)";
        }

        $lines = [
            $opening,
            '',
            '**3 practical tips for today:**',
            '1. **Active recall first** — '
                .($due > 0 ? "Knock out your **{$due} due flashcard(s)** before rereading notes." : 'Test yourself with a quick practice session.'),
            '2. **25 / 5 Pomodoro blocks** — Study for 25 minutes with notifications muted, then take a 5-minute stretch break.',
            '3. **Explain it simply** — Summarize a concept in your own words; gaps show you exactly what to review next.',
            '',
            '[Open Study Hub](/study) [Go to Dashboard](/dashboard)',
        ];

        return implode("\n", $lines);
    }

    private function handleThanks(User $user): string
    {
        return "You're welcome, {$this->firstName($user)}! Let me know anytime you want to check your XP, leaderboard rank, courses, assignments, or study flashcards.";
    }

    private function handleFarewell(User $user): string
    {
        return "See you soon, {$this->firstName($user)}! Keep up the great momentum on LSI. 👋";
    }

    private function handleGreeting(User $user, string $style): string
    {
        $progress = $user->activeSeasonProgress();
        $level = (int) ($progress?->level ?? 1);
        $xp = $this->formatXp($progress?->exp ?? 0);
        $streak = (int) ($user->current_streak ?? 0);
        $canClaim = $this->claimXpService->isEnabled() && $this->claimXpService->canClaim($user);

        if ($style === 'concise') {
            $claimHint = $canClaim ? ' Your daily XP is ready to claim!' : '';

            return "Hi **{$this->firstName($user)}**! Level {$level} · {$xp} XP · {$streak}-day streak.{$claimHint} Ask about your **XP, leaderboard, courses, assignments, exams, or flashcards**.";
        }

        $lines = [
            "Hey **{$this->firstName($user)}**! I'm **Echo**, your LSI learning assistant. 👋",
            '',
            "Quick snapshot: **Level {$level}** · **{$xp} XP** · **{$streak}-day streak**",
        ];

        if ($canClaim) {
            $claimAmount = $this->claimXpService->claimAmount($user);
            $lines[] = "✨ Your daily XP reward (**+{$claimAmount} XP**) is ready to claim — reply **yes** to claim it now!";
        }

        $lines[] = '';
        $lines[] = 'Here is what I can help you with right now:';
        $lines[] = '- **XP & progress:** "What is my XP and level?" or "Claim my daily XP"';
        $lines[] = '- **Leaderboard:** "Where am I on the leaderboard?"';
        $lines[] = '- **Courses & study:** "What lesson is next?" or "How many flashcards are due?"';
        $lines[] = '- **School work:** "Show my assignments", "Upcoming exams", or "My grades"';
        $lines[] = '- **Certificates & updates:** "My certificates" or "Latest announcements"';
        $lines[] = '';
        $lines[] = '[Go to Dashboard](/dashboard) [Open Study Hub](/study) [Browse Courses](/courses)';

        return implode("\n", $lines);
    }

    private function handleFallback(User $user): string
    {
        return "I'm sorry, {$this->firstName($user)}, but I'm here to help with your learning journey on **LSI**! I can assist you right away with:\n\n"
            ."- **Your progress:** \"What is my XP and level?\" or \"Claim my daily XP\"\n"
            ."- **Standings:** \"Where am I on the leaderboard?\"\n"
            ."- **Learning & study:** \"What should I do today?\", \"What lesson is next?\", or \"How many flashcards are due?\"\n"
            ."- **School work:** \"Show my assignments\", \"Upcoming exams\", or \"My grades\"\n"
            ."- **Account & updates:** \"My certificates\", \"Latest announcements\", or \"What is the difference between XP and points?\"\n\n"
            ."Is there something LSI-related I can help you with?\n\n"
            .'[Go to Dashboard](/dashboard) [Open Study Hub](/study) [Browse Courses](/courses) [Open Certificates](/study/certificates)';
    }
}
