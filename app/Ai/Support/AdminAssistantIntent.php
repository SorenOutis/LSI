<?php

declare(strict_types=1);

namespace App\Ai\Support;

/**
 * Lightweight keyword intent detection for Echo admin chat.
 * Used to mount only the write-tool groups relevant to the current message
 * so the model is not drowning in 50+ tools with MaxSteps(8).
 */
final class AdminAssistantIntent
{
    public const READ = 'read';

    public const CONVERSATIONAL = 'conversational';

    public const EXAMS = 'exams';

    public const GRADES = 'grades';

    public const USERS = 'users';

    public const SECTIONS = 'sections';

    public const COURSES = 'courses';

    public const ANNOUNCEMENTS = 'announcements';

    public const ASSIGNMENTS = 'assignments';

    public const MATERIALS = 'materials';

    public const ACTIVITY = 'activity';

    public const GAMIFICATION = 'gamification';

    public const SUPPORT = 'support';

    public const LESSONS = 'lessons';

    public const STUDY = 'study';

    public const PLATFORM = 'platform';

    public const EXPORT = 'export';

    public const ALL = 'all';

    /**
     * @return list<string>
     */
    public static function detect(string $message): array
    {
        $m = mb_strtolower(trim($message));

        if ($m === '') {
            return [self::CONVERSATIONAL];
        }

        if (self::isConversational($m)) {
            return [self::CONVERSATIONAL];
        }

        // Broad manage / help requests keep the full write surface.
        if (preg_match('/\b(manage everything|full access|all tools|do everything)\b/u', $m)) {
            return [self::ALL];
        }

        $groups = [];

        if (preg_match('/\b(exam|exams|quiz|test|question|multiple choice|true or false|true\/false|identification|enumeration|matching type|matching pair|essay|answer key|grading sheet|block student|publish|unpublish|proctor|midterm|prelim|final exam)\b/u', $m)
            || preg_match('/\b(?:question|item|number)\s*#?\d+\b/u', $m)) {
            $groups[] = self::EXAMS;
        }
        if (preg_match('/\b(grade|grades|score|scores|submission|marking|rubric|gradebook|percentage|remark|record grade)\b/u', $m)) {
            $groups[] = self::GRADES;
        }
        if (preg_match('/\b(student|students|user|users|password|enroll|account|admin account|roster|class list|new student|register)\b/u', $m)) {
            $groups[] = self::USERS;
        }
        if (preg_match('/\b(section|sections|class|classroom|block|timetable)\b/u', $m)) {
            $groups[] = self::SECTIONS;
        }
        if (preg_match('/\b(course|courses|curriculum|subject)\b/u', $m)) {
            $groups[] = self::COURSES;
        }
        if (preg_match('/\b(announce|announcement|announcements|notice|remind|notify|bulletin|broadcast|memo)\b/u', $m)) {
            $groups[] = self::ANNOUNCEMENTS;
        }
        if (preg_match('/\b(assignment|assignments|homework|deadline|due date|submit)\b/u', $m)) {
            $groups[] = self::ASSIGNMENTS;
        }
        if (preg_match('/\b(material|materials|document|handout|resource file|syllabus|upload|reading|worksheet|module)\b/u', $m)) {
            $groups[] = self::MATERIALS;
        }
        if (preg_match('/\b(activity|activities|activity task|performance task|lab score|practicum|recitation|project score)\b/u', $m)) {
            $groups[] = self::ACTIVITY;
        }
        if (preg_match('/\b(xp|badge|badges|reward|rewards|season|leaderboard|gamif|points|streak|level)\b/u', $m)) {
            $groups[] = self::GAMIFICATION;
        }
        if (preg_match('/\b(support ticket|ticket|tickets|ticket reply|help desk|complaint)\b/u', $m)) {
            $groups[] = self::SUPPORT;
        }
        if (preg_match('/\b(lesson|lessons|module quiz|lesson plan)\b/u', $m)) {
            $groups[] = self::LESSONS;
        }
        if (preg_match('/\b(study deck|study decks|flashcard|flashcards|flash card|flash cards|spaced repetition|spaced review|cloze|review cards|practice cards|deck insights|study cards|study hub)\b/u', $m)) {
            $groups[] = self::STUDY;
        }
        if (preg_match('/\b(maintenance|platform|all workspaces|every workspace|failed job|queue|system)\b/u', $m)) {
            $groups[] = self::PLATFORM;
        }
        if (preg_match('/\b(export|download|csv|xlsx|docx|pdf|excel|spreadsheet|document|word|powerpoint|pptx?|slides?|slide deck|(?<!study )(?<!flashcard )(?<!flash card )deck|presentation|worksheet|handout|tracker|lesson plan|module pack|rubric|exam paper|study guide|syllabus|cheat sheet|grade ?book|grade ?sheet|reports?|backup)\b/u', $m)) {
            $groups[] = self::EXPORT;
        }

        // Multi-step phrasing: "create a section and an exam" already matches both.
        // If the message only looks like a bare name or pure read, keep reads only.
        if ($groups === [] && self::looksLikeBareName($m)) {
            return [self::READ, self::USERS];
        }

        if ($groups === []) {
            // No domain keyword matched. Read-only questions stay cheap; a
            // message that asks for a change keeps the full write surface so
            // Echo never silently loses an action it used to be able to stage.
            return self::expressesWriteAction($m) ? [self::ALL] : [self::READ];
        }

        return array_values(array_unique($groups));
    }

    public static function expressesWriteAction(string $message): bool
    {
        return (bool) preg_match(
            '/\b(create|add|new|update|edit|change|delete|remove|post|publish|unpublish|close|reopen|send|notify|remind|assign|enroll|unenroll|upload|record|set|reset|award|deduct|schedule|approve|reject|import|export|generate|draft|make|build|move|archive|restore)\b/u',
            mb_strtolower($message),
        );
    }

    public static function isConversational(string $message): bool
    {
        $m = mb_strtolower(trim($message));
        if ($m === '' || mb_strlen($m) > 64) {
            return false;
        }

        // Never fast-path messages mentioning workspace domain concepts.
        if (preg_match('/\b(exam|quiz|test|student|user|grade|score|section|class|course|assign|announc|material|task|xp|badge|season|ticket|submission|workspace|report|export|maintenance|job|queue|lesson|study|flashcard|cloze|deck)\b/u', $m)) {
            return false;
        }

        return (bool) preg_match(
            '/^(?:(?:hi+|hey+|hello+|yo+|greetings|good\s+(?:morning|afternoon|evening|day)|kumusta|kamusta|thanks(?:\s+a\s+lot)?|thank\s+you(?:\s+so\s+much)?|ty|salamat|ok(?:ay)?|got\s+it|sounds\s+good|nice|cool|great|awesome|perfect|sure|bye|goodbye)(?:\s+(?:echo|there|friend|assistant|po))?|(?:who\s+are\s+you|what\s+can\s+you\s+do|how\s+can\s+you\s+help|help(?:\s+me)?))[\s!?.~]*$/u',
            $m,
        );
    }

    public static function looksLikeBareName(string $message): bool
    {
        $m = trim($message);
        if ($m === '' || mb_strlen($m) > 80) {
            return false;
        }

        // Reject common conversational greetings/pleasantries and obvious commands.
        if (self::isConversational($m) || preg_match('/[?!]|\b(hello|hi|hey|yo|thanks|thank|okay|ok|yes|no|sure|help|echo|kumusta|kamusta|morning|afternoon|evening|bye|test|testing|create|update|delete|show|list|export|grade|find|search|please|can you|how|what|when|where|why)\b/iu', $m)) {
            return false;
        }

        // 1–4 tokens of letters / hyphens / apostrophes only.
        return (bool) preg_match("/^[\p{L}][\p{L}\-']*(?:\s+[\p{L}][\p{L}\-']*){0,3}$/u", $m);
    }

    public static function isMultiStep(array $groups): bool
    {
        if (in_array(self::ALL, $groups, true)) {
            return true;
        }

        $writeGroups = array_diff($groups, [self::READ]);

        return count($writeGroups) >= 2;
    }
}
