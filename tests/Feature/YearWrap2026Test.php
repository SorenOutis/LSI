<?php

use App\Enums\StudyRating;
use App\Models\Assignment;
use App\Models\Badge;
use App\Models\ChatMessage;
use App\Models\ChatSession;
use App\Models\CommunityComment;
use App\Models\CommunityPost;
use App\Models\Course;
use App\Models\CourseCertificate;
use App\Models\CourseModule;
use App\Models\Exam;
use App\Models\ExamPart;
use App\Models\ExamSubmission;
use App\Models\GamificationHistory;
use App\Models\Grade;
use App\Models\Lesson;
use App\Models\LessonUserProgress;
use App\Models\Section;
use App\Models\StudyCard;
use App\Models\StudyDeck;
use App\Models\StudyReviewLog;
use App\Models\StudySession;
use App\Models\Submission;
use App\Models\User;
use App\Models\Workspace;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->travelTo(CarbonImmutable::create(2026, 12, 27, 14, 0, 0, config('app.timezone')));
});

it('auto-detects full 2026 learner activity across modules, exams, study, gamification, and community', function (): void {
    $workspace = Workspace::factory()->create();
    $user = User::factory()->create([
        'name' => 'Maria Santos',
        'first_name' => 'Maria',
        'email_verified_at' => now(),
        'has_paid_course_access' => true,
        'course_access_paid_at' => CarbonImmutable::create(2026, 6, 15, 10, 0, 0),
        'created_at' => CarbonImmutable::create(2026, 1, 10, 9, 0, 0),
    ]);
    $workspace->users()->attach($user->id, ['role' => Workspace::ROLE_STUDENT]);
    $user->forceFill(['current_workspace_id' => $workspace->id])->save();

    $course = Course::factory()->forWorkspace($workspace)->create(['name' => 'Modern Web Architecture']);
    $module = CourseModule::factory()->create(['course_id' => $course->id]);
    $lesson1 = Lesson::factory()->create(['course_module_id' => $module->id]);
    $lesson2 = Lesson::factory()->create(['course_module_id' => $module->id]);

    LessonUserProgress::query()->create([
        'user_id' => $user->id,
        'lesson_id' => $lesson1->id,
        'completed' => true,
        'completed_at' => CarbonImmutable::create(2026, 10, 12, 19, 0, 0),
    ]);
    LessonUserProgress::query()->create([
        'user_id' => $user->id,
        'lesson_id' => $lesson2->id,
        'completed' => true,
        'completed_at' => CarbonImmutable::create(2026, 10, 13, 20, 0, 0),
    ]);

    CourseCertificate::factory()->create([
        'workspace_id' => $workspace->id,
        'user_id' => $user->id,
        'course_id' => $course->id,
        'issued_at' => CarbonImmutable::create(2026, 10, 14, 21, 0, 0),
    ]);

    $exam = Exam::factory()->create([
        'workspace_id' => $workspace->id,
        'title' => 'Finals Assessment',
    ]);
    $examPart = ExamPart::factory()->create(['exam_id' => $exam->id]);
    $examSubmission = ExamSubmission::query()->create([
        'user_id' => $user->id,
        'exam_id' => $exam->id,
        'exam_part_id' => $examPart->id,
        'status' => 'submitted',
        'score' => 94.5,
    ]);
    DB::table('exam_submissions')
        ->where('id', $examSubmission->id)
        ->update(['created_at' => CarbonImmutable::create(2026, 10, 15, 19, 30, 0)]);

    $assignment = Assignment::query()->create([
        'workspace_id' => $workspace->id,
        'title' => 'Caching Lab',
        'is_active' => true,
    ]);
    Submission::query()->create([
        'user_id' => $user->id,
        'assignment_id' => $assignment->id,
        'submitted' => true,
        'status' => 'submitted',
        'submitted_at' => CarbonImmutable::create(2026, 10, 16, 18, 15, 0),
    ]);

    $deck = StudyDeck::factory()->create(['workspace_id' => $workspace->id]);
    $card = StudyCard::factory()->create(['study_deck_id' => $deck->id]);
    $session = StudySession::factory()->create([
        'workspace_id' => $workspace->id,
        'user_id' => $user->id,
        'study_deck_id' => $deck->id,
        'status' => 'completed',
        'cards_completed' => 10,
        'cards_correct' => 9,
        'completed_at' => CarbonImmutable::create(2026, 10, 17, 19, 0, 0),
    ]);

    StudyReviewLog::query()->create([
        'workspace_id' => $workspace->id,
        'user_id' => $user->id,
        'study_card_id' => $card->id,
        'study_session_id' => $session->id,
        'rating' => StudyRating::Good,
        'previous_ease' => 2.5,
        'next_ease' => 2.6,
        'elapsed_ms' => 120000,
        'reviewed_at' => CarbonImmutable::create(2026, 10, 17, 19, 10, 0),
    ]);

    $xpRow = GamificationHistory::query()->create([
        'user_id' => $user->id,
        'amount_xp' => 450,
        'amount_points' => 120,
        'reason' => 'Lesson Completed',
    ]);
    DB::table('gamification_histories')
        ->where('id', $xpRow->id)
        ->update(['created_at' => CarbonImmutable::create(2026, 10, 18, 20, 0, 0)]);

    $badge = Badge::query()->create([
        'name' => 'First Milestone',
        'workspace_id' => $workspace->id,
        'required_level' => 1,
    ]);
    $user->badges()->attach($badge->id, [
        'created_at' => CarbonImmutable::create(2026, 10, 18, 20, 0, 0),
        'updated_at' => CarbonImmutable::create(2026, 10, 18, 20, 0, 0),
    ]);

    $post = CommunityPost::query()->create([
        'workspace_id' => $workspace->id,
        'user_id' => $user->id,
        'content' => 'Finished Web Architecture!',
    ]);
    DB::table('community_posts')
        ->where('id', $post->id)
        ->update(['created_at' => CarbonImmutable::create(2026, 10, 19, 19, 0, 0)]);

    $comment = CommunityComment::query()->create([
        'post_id' => $post->id,
        'user_id' => $user->id,
        'content' => 'Great course.',
    ]);
    DB::table('community_comments')
        ->where('id', $comment->id)
        ->update(['created_at' => CarbonImmutable::create(2026, 10, 19, 19, 5, 0)]);

    $chatSession = ChatSession::query()->create([
        'user_id' => $user->id,
        'title' => 'Review help',
    ]);
    DB::table('chat_sessions')
        ->where('id', $chatSession->id)
        ->update(['created_at' => CarbonImmutable::create(2026, 10, 20, 19, 0, 0)]);

    $chatMessage = ChatMessage::query()->create([
        'session_id' => $chatSession->id,
        'role' => 'user',
        'content' => 'Summarize HTTP caching.',
    ]);
    DB::table('chat_messages')
        ->where('id', $chatMessage->id)
        ->update(['created_at' => CarbonImmutable::create(2026, 10, 20, 19, 1, 0)]);

    // Out-of-year record should be excluded
    $oldXp = GamificationHistory::query()->create([
        'user_id' => $user->id,
        'amount_xp' => 9999,
        'amount_points' => 999,
        'reason' => 'Old Year',
    ]);
    DB::table('gamification_histories')
        ->where('id', $oldXp->id)
        ->update(['created_at' => CarbonImmutable::create(2025, 12, 31, 23, 0, 0)]);

    $response = $this->actingAs($user)
        ->getJson(route('api.year-wrap', ['year' => 2026]));

    $response->assertOk()
        ->assertJsonPath('year', 2026)
        ->assertJsonPath('hasActivity', true)
        ->assertJsonPath('user.isPro', true)
        ->assertJsonPath('user.proUnlockedInYear', true)
        ->assertJsonPath('persona.title', 'Mastery Builder')
        ->assertJsonPath('learning.lessonsCompleted', 2)
        ->assertJsonPath('learning.coursesTouched', 1)
        ->assertJsonPath('learning.topCourseName', 'Modern Web Architecture')
        ->assertJsonPath('learning.certificatesEarned', 1)
        ->assertJsonPath('assessments.examsTaken', 1)
        ->assertJsonPath('assessments.averageScore', 94.5)
        ->assertJsonPath('assessments.highestScore.examTitle', 'Finals Assessment')
        ->assertJsonPath('assessments.assignmentsSubmitted', 1)
        ->assertJsonPath('study.cardsReviewed', 1)
        ->assertJsonPath('study.studySessionsCompleted', 1)
        ->assertJsonPath('study.studyMinutes', 2)
        ->assertJsonPath('study.accuracyRate', 90)
        ->assertJsonPath('gamification.xpEarned', 450)
        ->assertJsonPath('gamification.badgesEarned', 1)
        ->assertJsonPath('community.postsCount', 1)
        ->assertJsonPath('community.commentsCount', 1)
        ->assertJsonPath('community.aiChatsCount', 1)
        ->assertJsonPath('community.aiMessagesCount', 1)
        ->assertJsonPath('activity.busiestMonth.label', 'October')
        ->assertJsonPath('activity.peakTimeOfDay.label', 'Evening Learner');

    $slides = $response->json('slides');
    expect($slides)->toBe([
        'cover',
        'rhythm',
        'learning',
        'assessments',
        'study',
        'community',
        'summary',
    ]);
});

it('detects educator impact and assigns the Dedicated Mentor persona', function (): void {
    $workspace = Workspace::factory()->create();
    $educator = User::factory()->admin()->create([
        'name' => 'Prof. Cruz',
        'email_verified_at' => now(),
    ]);
    $workspace->users()->attach($educator->id, ['role' => Workspace::ROLE_OWNER]);
    $educator->forceFill(['current_workspace_id' => $workspace->id])->save();

    $section = Section::factory()->create(['workspace_id' => $workspace->id]);
    $student1 = User::factory()->create();
    $student2 = User::factory()->create();

    $exam = Exam::factory()->create([
        'workspace_id' => $workspace->id,
        'admin_id' => $educator->id,
        'title' => 'Midterm Exam',
    ]);
    $examPart = ExamPart::factory()->create(['exam_id' => $exam->id]);
    ExamSubmission::query()->create([
        'user_id' => $student1->id,
        'exam_id' => $exam->id,
        'exam_part_id' => $examPart->id,
        'status' => 'submitted',
        'score' => 88,
    ]);

    $assignment = Assignment::query()->create([
        'workspace_id' => $workspace->id,
        'admin_id' => $educator->id,
        'title' => 'Midterm Project',
        'is_active' => true,
    ]);
    Submission::query()->create([
        'user_id' => $student2->id,
        'assignment_id' => $assignment->id,
        'submitted' => true,
        'status' => 'graded',
        'graded_by' => $educator->id,
        'graded_at' => CarbonImmutable::create(2026, 9, 5, 11, 0, 0),
    ]);

    Grade::query()->create([
        'workspace_id' => $workspace->id,
        'user_id' => $student1->id,
        'section_id' => $section->id,
        'subject' => 'Computer Science',
        'period' => 'Midterm',
        'score' => 92,
        'max_score' => 100,
        'recorded_by' => $educator->id,
    ]);

    $this->actingAs($educator)
        ->getJson(route('api.year-wrap', ['year' => 2026]))
        ->assertOk()
        ->assertJsonPath('hasActivity', true)
        ->assertJsonPath('persona.title', 'Dedicated Mentor')
        ->assertJsonPath('educator.hasEducatorActivity', true)
        ->assertJsonPath('educator.examsCreated', 1)
        ->assertJsonPath('educator.assignmentsCreated', 1)
        ->assertJsonPath('educator.submissionsGraded', 1)
        ->assertJsonPath('educator.gradesRecorded', 1)
        ->assertJsonPath('educator.studentsReached', 2)
        ->assertJsonPath('slides', ['cover', 'educator', 'summary']);
});

it('handles zero-activity users gracefully with only cover and summary slides', function (): void {
    $workspace = Workspace::factory()->create();
    $newUser = User::factory()->create([
        'name' => 'Alex Rivera',
        'email_verified_at' => now(),
        'longest_streak' => 1,
        'created_at' => CarbonImmutable::create(2026, 12, 27, 9, 0, 0),
    ]);
    $workspace->users()->attach($newUser->id, ['role' => Workspace::ROLE_STUDENT]);
    $newUser->forceFill(['current_workspace_id' => $workspace->id])->save();

    $levelOneBadge = Badge::query()->create([
        'name' => 'Level 1 Badge',
        'workspace_id' => $workspace->id,
        'required_level' => 1,
    ]);
    $newUser->badges()->attach($levelOneBadge->id, [
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $this->actingAs($newUser)
        ->getJson(route('api.year-wrap', ['year' => 2026]))
        ->assertOk()
        ->assertJsonPath('hasActivity', false)
        ->assertJsonPath('persona.title', 'Day One Explorer')
        ->assertJsonPath('slides', ['cover', 'summary'])
        ->assertJsonPath('highlights', []);
});

it('strictly isolates 2026 wrap data per user', function (): void {
    $userA = User::factory()->create(['email_verified_at' => now()]);
    $userB = User::factory()->create(['email_verified_at' => now()]);

    GamificationHistory::query()->create([
        'user_id' => $userA->id,
        'amount_xp' => 1200,
        'amount_points' => 300,
        'reason' => 'Big Quest',
    ]);

    $this->actingAs($userB)
        ->getJson(route('api.year-wrap', ['year' => 2026]))
        ->assertOk()
        ->assertJsonPath('hasActivity', false)
        ->assertJsonPath('gamification.xpEarned', 0);
});

it('rolls over automatically to 2027 in Dec 2027 and Jan 2028 and excludes December signups', function (): void {
    // Dec 27, 2026: student joined Dec 5, 2026 (> 24h ago) must NOT see 2026 Wrap
    $decStudent2026 = User::factory()->create([
        'email_verified_at' => now(),
        'created_at' => CarbonImmutable::create(2026, 12, 5, 10, 0, 0),
    ]);
    $this->actingAs($decStudent2026)
        ->get(route('dashboard'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('yearWrap.available', false)
            ->where('yearWrap.year', 2026));

    // Travel to Dec 28, 2027: auto-activates 2027 Wrap for pre-Dec-2027 users only
    $this->travelTo(CarbonImmutable::create(2027, 12, 28, 12, 0, 0, config('app.timezone')));

    $returning2027 = User::factory()->create([
        'email_verified_at' => now(),
        'created_at' => CarbonImmutable::create(2027, 6, 15, 10, 0, 0),
    ]);
    $decStudent2027 = User::factory()->create([
        'email_verified_at' => now(),
        'created_at' => CarbonImmutable::create(2027, 12, 10, 10, 0, 0),
    ]);

    $this->actingAs($returning2027)
        ->get(route('dashboard'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('yearWrap.available', true)
            ->where('yearWrap.year', 2027)
            ->where('yearWrap.tourId', 'year-wrap-2027'));

    $this->actingAs($returning2027)
        ->getJson(route('api.year-wrap', ['year' => 2027]))
        ->assertOk();

    $this->actingAs($returning2027)
        ->getJson(route('api.year-wrap', ['year' => 2026]))
        ->assertNotFound();

    $this->actingAs($decStudent2027)
        ->get(route('dashboard'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('yearWrap.available', false)
            ->where('yearWrap.year', 2027));

    // Travel to Jan 15, 2028: 2027 Wrap stays active through Jan 31, 2028
    $this->travelTo(CarbonImmutable::create(2028, 1, 15, 12, 0, 0, config('app.timezone')));

    $this->actingAs($returning2027)
        ->get(route('dashboard'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('yearWrap.available', true)
            ->where('yearWrap.year', 2027));
});

it('persists seen state via onboarding tour endpoint and exposes it on the dashboard prop', function (): void {
    $user = User::factory()->create([
        'email_verified_at' => now(),
        'created_at' => CarbonImmutable::create(2026, 10, 15, 9, 0, 0),
    ]);

    $this->actingAs($user)
        ->get(route('dashboard'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('yearWrap.available', true)
            ->where('yearWrap.year', 2026)
            ->where('yearWrap.tourId', 'year-wrap-2026')
            ->where('yearWrap.seen', false));

    $this->actingAs($user)
        ->post(route('onboarding.store', ['tour' => 'year-wrap-2026']), ['status' => 'done'])
        ->assertRedirect();

    $this->actingAs($user)
        ->get(route('dashboard'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('yearWrap.seen', true));
});

it('rejects unauthenticated requests and unsupported years', function (): void {
    $this->getJson(route('api.year-wrap', ['year' => 2026]))
        ->assertUnauthorized();

    $user = User::factory()->create([
        'email_verified_at' => now(),
        'created_at' => CarbonImmutable::create(2026, 10, 15, 9, 0, 0),
    ]);

    $this->actingAs($user)
        ->getJson(route('api.year-wrap', ['year' => 2024]))
        ->assertNotFound();
});
