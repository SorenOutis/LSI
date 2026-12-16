<?php

namespace Database\Seeders;

use App\Enums\LessonItemType;
use App\Enums\StudyDeckStatus;
use App\Models\Course;
use App\Models\CourseModule;
use App\Models\Lesson;
use App\Models\LessonItem;
use App\Models\StudyDeck;
use App\Models\StudyDeckCategory;
use App\Models\User;
use App\Models\Workspace;
use Database\Seeders\Curriculum\AiMachineLearningCurriculum;
use Database\Seeders\Curriculum\CloudFoundationsCurriculum;
use Database\Seeders\Curriculum\CourseCurriculum;
use Database\Seeders\Curriculum\CybersecurityCurriculum;
use Database\Seeders\Curriculum\DataStructuresCurriculum;
use Database\Seeders\Curriculum\DevOpsEngineeringCurriculum;
use Database\Seeders\Curriculum\GitCollaborationCurriculum;
use Database\Seeders\Curriculum\ItSupportCurriculum;
use Database\Seeders\Curriculum\LinuxAdministrationCurriculum;
use Database\Seeders\Curriculum\NetworkingCurriculum;
use Database\Seeders\Curriculum\PythonAutomationCurriculum;
use Database\Seeders\Curriculum\SqlDatabaseCurriculum;
use Database\Seeders\Curriculum\WebDevelopmentCurriculum;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Storage;

class CourseCatalogSeeder extends Seeder
{
    /**
     * Course names from the retired catalog. They are removed before the
     * certification curriculum is seeded so an existing demo database does not
     * accumulate duplicate or orphaned courses.
     *
     * @var list<string>
     */
    private const RETIRED_COURSES = [
        'Introduction to Computer Science',
        'Web Development Basics',
        'Mathematics Fundamentals',
        'Computer Science Foundations',
        'Web Development Essentials',
        'Object-Oriented Programming & Design',
    ];

    /**
     * Category slugs from the retired catalog. Empty categories are removed
     * after the new catalog is seeded so the study hub does not show dead filters.
     *
     * @var list<string>
     */
    private const RETIRED_CATEGORY_SLUGS = [
        'algorithms',
        'networks',
        'databases',
        'computer-systems',
        'data-structures',
        'security',
        'web-frontend',
        'web-apis',
        'machine-learning',
        'deep-learning-llms',
        'oop-fundamentals',
        'architecture-patterns',
    ];

    /**
     * Minimalist editorial cover images committed under `public/images/courses/`
     * and copied onto the `public` storage disk (`course-covers/`) during seeding
     * so Filament admin and student views resolve them identically.
     *
     * @var array<class-string<CourseCurriculum>, string>
     */
    private const COURSE_COVER_IMAGES = [
        SqlDatabaseCurriculum::class => 'sql-databases.jpg',
        GitCollaborationCurriculum::class => 'git-collaboration.jpg',
        NetworkingCurriculum::class => 'networking.jpg',
        CybersecurityCurriculum::class => 'cybersecurity.jpg',
        PythonAutomationCurriculum::class => 'python-automation.jpg',
        LinuxAdministrationCurriculum::class => 'linux-administration.jpg',
        CloudFoundationsCurriculum::class => 'cloud-foundations.jpg',
        DevOpsEngineeringCurriculum::class => 'devops-engineering.jpg',
        WebDevelopmentCurriculum::class => 'web-development.jpg',
        DataStructuresCurriculum::class => 'data-structures.jpg',
        AiMachineLearningCurriculum::class => 'ai-machine-learning.jpg',
        ItSupportCurriculum::class => 'it-support.jpg',
    ];

    /**
     * Seed the certification catalog with lessons, decks, and cards.
     */
    public function run(): void
    {
        $owner = User::query()->where('email', 'admin@example.com')->first()
            ?? User::query()->where('is_admin', true)->orderBy('id')->first();

        if (! $owner) {
            $this->command?->warn('No administrator account found; skipping the course catalog.');

            return;
        }

        $workspace = $owner->workspaces()
            ->whereNull('workspaces.archived_at')
            ->orderBy('workspaces.id')
            ->first()
            ?? Workspace::createForOwner($owner, 'Course Catalog Workspace');

        $this->retireLegacyCatalog($workspace);

        $curricula = $this->curricula();
        $categories = $this->seedCategories($curricula, $workspace, $owner);

        foreach ($curricula as $curriculum) {
            $this->seedCurriculum($curriculum, $categories, $workspace, $owner);
        }

        $this->retireLegacyCategories($workspace);
    }

    /**
     * @return list<CourseCurriculum>
     */
    private function curricula(): array
    {
        return [
            new SqlDatabaseCurriculum,
            new GitCollaborationCurriculum,
            new NetworkingCurriculum,
            new CybersecurityCurriculum,
            new PythonAutomationCurriculum,
            new LinuxAdministrationCurriculum,
            new CloudFoundationsCurriculum,
            new DevOpsEngineeringCurriculum,
            new WebDevelopmentCurriculum,
            new DataStructuresCurriculum,
            new AiMachineLearningCurriculum,
            new ItSupportCurriculum,
        ];
    }

    /**
     * Ensure the curriculum's minimalist cover image exists on the public disk
     * under `course-covers/` so Filament FileUpload, ImageColumn, and student
     * Course pages all render it without broken links.
     */
    private function seedCourseCoverPhoto(CourseCurriculum $curriculum): ?string
    {
        $filename = self::COURSE_COVER_IMAGES[$curriculum::class] ?? null;

        if ($filename === null) {
            return null;
        }

        $sourcePath = public_path("images/courses/{$filename}");

        if (! is_file($sourcePath)) {
            return null;
        }

        $targetPath = "course-covers/{$filename}";
        $disk = Storage::disk('public');

        if (! $disk->exists($targetPath) || $disk->size($targetPath) !== filesize($sourcePath)) {
            $contents = file_get_contents($sourcePath);

            if ($contents !== false) {
                $disk->put($targetPath, $contents, 'public');
            }
        }

        return $targetPath;
    }

    /**
     * @param  list<CourseCurriculum>  $curricula
     * @return array<string, StudyDeckCategory>
     */
    private function seedCategories(array $curricula, Workspace $workspace, User $owner): array
    {
        $categories = [];

        foreach ($curricula as $curriculum) {
            foreach ($curriculum->categories() as $definition) {
                $categories[$definition['slug']] = StudyDeckCategory::withoutGlobalScopes()->updateOrCreate(
                    [
                        'workspace_id' => $workspace->id,
                        'slug' => $definition['slug'],
                    ],
                    [
                        'admin_id' => $owner->id,
                        'name' => $definition['name'],
                        'description' => $definition['description'],
                        'sort_order' => $definition['sort_order'],
                    ],
                );
            }
        }

        return $categories;
    }

    /**
     * @param  array<string, StudyDeckCategory>  $categories
     */
    private function seedCurriculum(
        CourseCurriculum $curriculum,
        array $categories,
        Workspace $workspace,
        User $owner,
    ): void {
        $courseMeta = $curriculum->course();

        $course = Course::withoutGlobalScopes()->updateOrCreate(
            [
                'workspace_id' => $workspace->id,
                'name' => $courseMeta['name'],
            ],
            [
                'description' => $courseMeta['description'],
                'learner_badge_name' => $courseMeta['learner_badge_name'],
                'learner_badge_description' => $courseMeta['learner_badge_description'],
                'total_lessons' => 0,
                'admin_id' => $owner->id,
            ],
        );

        $coverPath = $this->seedCourseCoverPhoto($curriculum);
        if ($coverPath !== null && blank($course->cover_photo)) {
            $course->forceFill(['cover_photo' => $coverPath])->save();
        }

        $topics = $curriculum->topics();
        $moduleSpecs = $this->moduleSpecsFor($courseMeta, count($topics));

        $existingModules = CourseModule::withoutGlobalScopes()
            ->where('course_id', $course->id)
            ->get();
        $existingLessonsByTitle = Lesson::withoutGlobalScopes()
            ->whereIn('course_module_id', $existingModules->pluck('id'))
            ->get()
            ->keyBy('title');

        $activeModules = [];

        foreach ($moduleSpecs as $specIndex => $spec) {
            $activeModules[$specIndex] = CourseModule::withoutGlobalScopes()->updateOrCreate(
                [
                    'course_id' => $course->id,
                    'title' => $spec['title'],
                ],
                [
                    'description' => $spec['description'],
                    'sort_order' => $specIndex + 1,
                    'workspace_id' => $workspace->id,
                    'admin_id' => $owner->id,
                ],
            );
        }

        $lessonsPerModule = max(1, (int) ceil(count($topics) / count($activeModules)));
        $positionInModule = array_fill(0, count($activeModules), 0);

        foreach ($topics as $topicIndex => $topic) {
            $moduleIndex = min(count($activeModules) - 1, intdiv($topicIndex, $lessonsPerModule));
            $targetModule = $activeModules[$moduleIndex];
            $existingLesson = $existingLessonsByTitle->get($topic['lesson_title']);

            $lessonData = [
                'course_module_id' => $targetModule->id,
                'content' => $topic['content'],
                'objectives' => $topic['objectives'],
                'key_takeaways' => $topic['key_takeaways'],
                'estimated_minutes' => $topic['lesson_minutes'],
                'sort_order' => $positionInModule[$moduleIndex]++,
                'workspace_id' => $workspace->id,
                'admin_id' => $owner->id,
            ];

            if ($existingLesson !== null) {
                $existingLesson->forceFill($lessonData)->save();
                $lesson = $existingLesson;
            } else {
                $lesson = Lesson::withoutGlobalScopes()->updateOrCreate(
                    [
                        'course_module_id' => $targetModule->id,
                        'title' => $topic['lesson_title'],
                    ],
                    $lessonData,
                );
            }

            LessonItem::withoutGlobalScopes()->updateOrCreate(
                [
                    'lesson_id' => $lesson->id,
                    'type' => LessonItemType::Reading,
                ],
                [
                    'workspace_id' => $workspace->id,
                    'title' => 'Read the lesson',
                    'sort_order' => 0,
                    'estimated_minutes' => $lesson->estimated_minutes ?? 15,
                    'is_required' => true,
                    'body' => $lesson->content,
                ],
            );

            $this->seedDeckForTopic($topic, $lesson, $categories, $workspace, $owner);
        }

        // Remove any legacy single-module shell left empty after grouping into thematic modules.
        $activeModuleIds = array_map(static fn (CourseModule $m): int => $m->id, $activeModules);
        CourseModule::withoutGlobalScopes()
            ->where('course_id', $course->id)
            ->whereNotIn('id', $activeModuleIds)
            ->whereDoesntHave('lessons')
            ->delete();

        $lessonCount = Lesson::withoutGlobalScopes()
            ->whereIn('course_module_id', CourseModule::withoutGlobalScopes()
                ->where('course_id', $course->id)
                ->pluck('id'))
            ->count();

        $course->forceFill(['total_lessons' => $lessonCount])->save();
    }

    /**
     * Split multi-lesson courses into three scannable milestone modules so the
     * syllabus reads as clear phases rather than one flat list.
     *
     * @param  array<string, mixed>  $courseMeta
     * @return list<array{title: string, description: string}>
     */
    private function moduleSpecsFor(array $courseMeta, int $topicCount): array
    {
        if ($topicCount < 6) {
            return [[
                'title' => (string) $courseMeta['module_title'],
                'description' => (string) $courseMeta['module_description'],
            ]];
        }

        return [
            [
                'title' => 'Part 1 · Foundations',
                'description' => 'Core mental models, vocabulary, and building blocks.',
            ],
            [
                'title' => 'Part 2 · Core Techniques',
                'description' => 'Working patterns, tradeoffs, and day-to-day execution.',
            ],
            [
                'title' => 'Part 3 · Applied Mastery',
                'description' => 'Production workflows, reliability, and exam-ready synthesis.',
            ],
        ];
    }

    /**
     * @param  array<string, mixed>  $definition
     * @param  array<string, StudyDeckCategory>  $categories
     */
    private function seedDeckForTopic(
        array $definition,
        Lesson $lesson,
        array $categories,
        Workspace $workspace,
        User $owner,
    ): void {
        $deck = StudyDeck::withoutGlobalScopes()->updateOrCreate(
            [
                'workspace_id' => $workspace->id,
                'slug' => $definition['slug'],
            ],
            [
                'admin_id' => $owner->id,
                'title' => $definition['title'],
                'description' => $definition['description'],
                'subject' => $definition['subject'],
                'study_deck_category_id' => $categories[$definition['category']]->id,
                'estimated_minutes' => $definition['estimated_minutes'],
                'status' => StudyDeckStatus::Published,
                'source_type' => 'manual',
                'source_lesson_id' => $lesson->id,
                'new_cards_per_day' => 20,
                'reviews_per_day' => 100,
                'practice_mode' => 'self_rated',
                'practice_xp' => 10,
                'explain_with_echo' => true,
                'published_at' => now(),
            ],
        );

        LessonItem::withoutGlobalScopes()->updateOrCreate(
            [
                'lesson_id' => $lesson->id,
                'study_deck_id' => $deck->id,
            ],
            [
                'workspace_id' => $workspace->id,
                'type' => LessonItemType::StudyDeck,
                'title' => $deck->title,
                'sort_order' => 1,
                'is_required' => true,
            ],
        );

        $this->syncDeckCards($deck, $definition['cards'], $definition['key_takeaways'] ?? []);
    }

    /**
     * Sync a deck's cards from the authored definition by position.
     *
     * Existing cards are updated in place, never deleted and recreated.
     * Student progress (card states, session items, review logs) points at
     * the card id, so keeping the same row preserves that progress while
     * still delivering authored wording fixes. Decks that already have
     * cards keep their extra cards; only positions in the definition are
     * synced, and a missing position is created.
     *
     * @param  list<array<string, mixed>>  $cardDefinitions
     * @param  list<string>  $keyTakeaways
     */
    private function syncDeckCards(StudyDeck $deck, array $cardDefinitions, array $keyTakeaways = []): void
    {
        $existingByPosition = $deck->cards()
            ->orderBy('position')
            ->orderBy('id')
            ->get()
            ->keyBy('position');

        foreach ($cardDefinitions as $position => $card) {
            $explanation = isset($card['explanation']) && trim((string) $card['explanation']) !== ''
                ? (string) $card['explanation']
                : $this->deriveExplanation($card, $keyTakeaways, $position);

            $attributes = [
                'type' => $card['type'],
                'front' => $card['front'],
                'back' => $card['back'] ?? null,
                'options' => $card['options'] ?? null,
                'answer_text' => $card['answer_text'] ?? null,
                'explanation' => $explanation,
                'position' => $position,
            ];

            $existing = $existingByPosition->get($position);

            if ($existing !== null) {
                $existing->forceFill($attributes)->save();

                continue;
            }

            $deck->cards()->create($attributes);
        }
    }

    /**
     * Pick the most relevant authored lesson takeaway as a concise explanation
     * for basic cards that don't specify a custom explanation.
     *
     * @param  array<string, mixed>  $card
     * @param  list<string>  $keyTakeaways
     */
    private function deriveExplanation(array $card, array $keyTakeaways, int $position): ?string
    {
        $takeaways = array_values(array_filter(
            array_map(static fn ($t): string => trim((string) $t), $keyTakeaways),
            static fn (string $t): bool => $t !== '',
        ));

        if ($takeaways === []) {
            return null;
        }

        $haystack = mb_strtolower((string) ($card['front'] ?? '').' '.(string) ($card['back'] ?? ''));
        $tokens = array_unique(array_filter(
            preg_split('/[^a-z0-9]+/i', $haystack) ?: [],
            static fn (string $w): bool => mb_strlen($w) >= 4,
        ));

        $bestIndex = $position % count($takeaways);
        $bestScore = -1;

        foreach ($takeaways as $index => $takeaway) {
            $lower = mb_strtolower($takeaway);
            $score = 0;
            foreach ($tokens as $token) {
                if (str_contains($lower, $token)) {
                    $score++;
                }
            }

            if ($score > $bestScore) {
                $bestScore = $score;
                $bestIndex = $index;
            }
        }

        return $takeaways[$bestIndex];
    }

    /**
     * Remove retired course rows and the decks that were sourced from them.
     */
    private function retireLegacyCatalog(Workspace $workspace): void
    {
        $courseIds = Course::withoutGlobalScopes()
            ->where('workspace_id', $workspace->id)
            ->whereIn('name', self::RETIRED_COURSES)
            ->pluck('id');

        if ($courseIds->isEmpty()) {
            return;
        }

        $moduleIds = CourseModule::withoutGlobalScopes()
            ->whereIn('course_id', $courseIds)
            ->pluck('id');

        $lessonIds = Lesson::withoutGlobalScopes()
            ->whereIn('course_module_id', $moduleIds)
            ->pluck('id');

        StudyDeck::withoutGlobalScopes()
            ->whereIn('source_lesson_id', $lessonIds)
            ->delete();

        Lesson::withoutGlobalScopes()->whereIn('id', $lessonIds)->delete();

        CourseModule::withoutGlobalScopes()->whereIn('id', $moduleIds)->delete();

        Course::withoutGlobalScopes()->whereIn('id', $courseIds)->delete();
    }

    /**
     * Remove empty categories left behind by the retired catalog.
     */
    private function retireLegacyCategories(Workspace $workspace): void
    {
        $categories = StudyDeckCategory::withoutGlobalScopes()
            ->where('workspace_id', $workspace->id)
            ->whereIn('slug', self::RETIRED_CATEGORY_SLUGS)
            ->get();

        foreach ($categories as $category) {
            $isInUse = StudyDeck::withoutGlobalScopes()
                ->where('study_deck_category_id', $category->id)
                ->exists();

            if (! $isInUse) {
                $category->delete();
            }
        }
    }
}
