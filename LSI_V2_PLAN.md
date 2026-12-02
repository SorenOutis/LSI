# LSI v2 — Study & Recall Layer

### Codebase analysis + implementation plan

> **Status: Phases 1–8 implemented.**
> **Goal:** turn LSI from an assess-only product into a **learn → practice → assess → react** loop, starting with spaced-repetition flashcards and server-graded practice.
> **Scope guard:** this is a new pillar *inside* the existing Laravel + Inertia app, **not a rewrite**. The exam engine, XP economy, workspaces, and page-gating system are reused as-is.

---

## 0. TL;DR

LSI v2 ships one new student pillar called **Study**, between My Courses and Activity Hub:

1. A teacher builds a deck — manually, from CSV, from an existing **closed** exam, or (later) AI-generated from a lesson/material.
2. A student opens `/study` and sees today's queue: cards that are due plus a capped number of new cards.
3. They flip and self-grade each card (Again / Hard / Good / Easy). The **server** schedules the next due date (SM-2+ variant) and writes an append-only review log.
4. Progress is visible the same day: streak day, XP (capped + idempotent), deck mastery, 7-day forecast.
5. **Practice** mode reuses the same cards as a server-graded MCQ / typed quiz so teachers can drill before an exam.

**v2.0 = phases 1–5 (≈ 14 dev-days).** Phases 6–8 add analytics, AI generation, and hardening.

---

## 1. Codebase analysis

### 1.1 Verified stack

| Layer | Reality |
| --- | --- |
| Backend | Laravel 12, PHP 8.4, Octane (long-running workers), Pest 4 |
| Frontend | Inertia 2 (deferred props available) + Vue 3.5 + TypeScript, **SSR enabled** (`inertia:start-ssr`) |
| Styling | Tailwind 4, design tokens `surface-card`, warm cream palette, dark variants |
| Admin | Filament **5.6**, resources under `app/Filament/Resources/{Name}/{Name}Resource.php` with `Schemas/`, `Tables/`, `Pages/` |
| Routing on the client | Wayfinder (`@/routes`, `@/actions`) — regenerated after route changes |
| Tenancy | `App\Models\Concerns\BelongsToWorkspace` + scoped `WorkspaceContext`, queue payload propagates `workspace_id` |
| DB | sqlite locally, Postgres in prod (jsonb casts exist) — migrations must stay driver-neutral |
| Queues | database locally, redis + Horizon in prod |

### 1.2 Existing systems to reuse (do not rebuild)

| System | Where | How Study uses it |
| --- | --- | --- |
| Exam questions | `ExamPart.questions` (JSON), `QuestionType` enum | Source for auto-built decks; one question → one card |
| Per-question correctness | `ExamAnswerReportService` (mirrors `ExamController::submitPart`) | Identifies wrong answers for weak-spot drilling (P1) |
| Answer matching | `App\Support\IdentificationAnswerMatcher`, `MatchingAnswerMatcher` | Typed-answer grading in Practice — never re-implement |
| Lessons | `Lesson`, `LessonQuiz.questions` | Link a deck to a lesson; practice parity |
| Library | `LearningMaterial` + section pivot | Same section-targeting pattern for decks |
| XP | `User::recordGamificationHistory`, `SeasonProgress`, `SectionProgress::levelFromExp`, `ClaimXpService` | Study XP with a daily ledger + section/season mirror |
| XP sync guard | `App\Support\GamificationSyncContext` | Prevent double history rows when mirroring |
| Page gating | `EnsureStudentPageIsAvailable`, `StudentPageRegistry`, `AppSidebar.isPageVisibleInNav`, Filament `StudentPageControls` | Add the `study` key once; everything else follows |
| UI primitives | `resources/js/components/ui/*`, dashboard cards, skeletons | Consistent shell, no new design language |
| AI | `AiQuestionGeneratorService`, `AiSdkProviderService`, `AiBudgetManager`, tool registry | Deck generation from material (P7) |

### 1.3 Constraints that shape the design

1. **Tenant isolation is non-negotiable.** Every new content table carries `workspace_id` and uses `BelongsToWorkspace`; per-user review state also carries it so switching workspaces cannot leak progress.
2. **Octane.** No static caches, no request state in singletons — services are stateless; cache keys include user/deck ids.
3. **SSR.** New Vue pages must not touch `window`/`document` at setup time; keyboard handlers go in `onMounted`.
4. **Answer-key confidentiality.** A deck generated from an exam must never exist while that exam is still open — this is a hard guard, not a UI nicety.
5. **Economy integrity.** Existing XP is ledgered (`daily_xp_claims` insertOrIgnore + unique key). Study must match that discipline or leaderboards break.
6. **No new composer/npm dependencies.** CSV via native `fgetcsv`; charts via existing components (no chart lib is installed).
7. **CarbonImmutable app-wide.** All date math must reassign (`$d = $d->addDay()`), else loops never terminate.
8. **Query budget matters.** Repo already has perf-analysis docs; hub and review endpoints get explicit budgets (§6.5).

---

## 2. Product definition

### 2.1 The v2 loop

```
      ┌────────────┐      ┌──────────────┐      ┌──────────┐      ┌─────────────┐
      │   LEARN    │ ───▶ │   PRACTICE   │ ───▶ │  ASSESS  │ ───▶ │   REACT     │
      │ Courses /  │      │ Study decks, │      │  Exams,  │      │ mastery map,│
      │ Library    │      │ SRS review   │      │  quizzes │      │ weak spots  │
      └────────────┘      └──────────────┘      └──────────┘      └──────┬──────┘
             ▲                                                          │
             └──────────────── next queue / reteach ◀───────────────────┘
```

Assessment today is a terminal event: take exam → see score. v2 makes it a signal that feeds tomorrow's practice.

### 2.2 Feature map

| # | Feature | Value | Priority |
| --- | --- | --- | --- |
| F1 | Spaced-repetition flashcards (per-student scheduling) | Retention instead of cramming | **P0** |
| F2 | Study hub with today's queue + deck list + due counts | One place to start studying | **P0** |
| F3 | Teacher deck authoring (Filament, manual + CSV) | Content supply | **P0** |
| F4 | Review player (flip, 4 ratings, keyboard, session resume) | The core interaction | **P0** |
| F5 | Practice drills (MCQ + typed answer, server-graded) | Exam readiness | **P0** |
| F6 | XP + streak + badge integration (capped, idempotent) | Motivation, parity with exams | **P0** |
| F7 | Deck generated from a closed exam | Instant content, teacher 1 click | **P1** |
| F8 | Dashboard 'Today's review' card + activity hub tab | Discoverability | **P1** |
| F9 | Student analytics (retention, forecast, mastery) | Shows progress honestly | **P1** |
| F10 | Teacher class mastery dashboard (weakest cards/topics) | 'What to reteach next' | **P2** |
| F11 | AI deck generation from lesson/material | Content at scale | **P2** |
| F12 | 'Explain this card' via existing Echo chat | In-context tutoring | **P2** |
| F13 | Student-created personal decks | Ownership | **P3** |
| F14 | Assigned decks with due dates | Teacher control | **P3** |
| F15 | Reminder notifications (review due) | Retention | **P3** |

### 2.3 Explicit non-goals for v2.0

- Rewriting the dashboard, exam engine, or course player.
- Public/shared deck marketplace, multiplayer study games, native app.
- Offline review, audio cards, image occlusion.
- Anki import/export (can be added later without schema changes).

---

## 3. UX architecture

### 3.1 Routes

| Method | URI | Name | Page | Purpose |
| --- | --- | --- | --- | --- |
| GET | `/study` | `study.index` | `Study/Index` | Hub: today queue, decks, 7-day strip |
| GET | `/study/decks/{deck}` | `study.decks.show` | `Study/Show` | Deck detail, mastery, deferred analytics |
| POST | `/study/review` | `study.review.start` | — | Start mixed session across all visible decks |
| POST | `/study/decks/{deck}/review` | `study.decks.review` | — | Start deck session → redirect |
| GET | `/study/sessions/{session}` | `study.sessions.show` | `Study/Review` | Review player (refresh-safe) |
| POST | `/api/study/sessions/{session}/reviews` | `study.reviews.store` | — | Grade one card |
| POST | `/api/study/sessions/{session}/complete` | `study.sessions.complete` | — | Finish session |
| GET | `/study/sessions/{session}/summary` | `study.sessions.summary` | `Study/Summary` | Result screen (refresh-safe) |
| POST | `/study/decks/{deck}/practice` | `study.decks.practice` | — | Start practice session → redirect |
| GET | `/study/practice/{session}` | `study.practice.show` | `Study/Practice` | Quiz view (answers withheld) |
| POST | `/api/study/practice/{session}/submit` | `study.practice.submit` | — | Grade whole attempt server-side |
| GET | `/api/study/queue` | `study.queue` | — | Due counts for live badges |

All student routes: `auth` + `verified` + `student.page:study`. API routes additionally `throttle:study` (120/min per user, defined in `AppServiceProvider` next to the existing limiters).

**Why POST-to-start then GET-the-player:** a GET that mutates would double-create sessions on refresh/back. The session is durable, resumable, and idempotent; refresh never reshuffles the queue.

### 3.2 Navigation

- `StudentPageRegistry::pages()` gains: `'study' => ['label' => 'Study', 'path' => '/study', 'description' => 'Flashcards, spaced review, and practice drills.']`.
- `defaults()` derives from `pages()`, so the Filament `StudentPageControls` page, the gating middleware, and `sharedForPath` pick it up automatically.
- `resources/js/components/AppSidebar.vue`: add `{ title: 'Study', href: '/study', icon: Brain, studentPageKey: 'study' }` **after My Courses** (learn → practise → assess reads correctly).
- `resources/js/types/studentPageControls.ts` needs no change (keys are `Record<string, …>`).

### 3.3 Screens

**`Study/Index.vue` — hub**
- Hero: due today + new available + streak day; primary CTA `Review (N)`.
- Deck grid: title, subject, due/new counts, mastery bar, last studied.
- 7-day review strip (bars), empty state that points teachers to publish a deck.
- Mobile: single column, sticky start button.

**`Study/Show.vue` — deck**
- Header: title, subject, section badges, source ('From Exam: Midterm').
- Stats: due / new / learning / review, mastery %, estimated minutes.
- Buttons: Review, Practice; card browser (paginated, for self-check only).
- Deferred prop `analytics` (see §9) so the page paints fast.

**`Study/Review.vue` — player**
- Full-width card, front → flip (space) → back + rating bar with next-interval preview (`Good · 4d`).
- Keys: `Space` flip, `1–4` rate, `Esc` exit confirm, `U` undo last rating (within 10s, server-side reversal).
- Progress `12 / 40`, session timer hidden by default.
- Rating buttons disabled until flipped (prevents blind grading).
- Respect `prefers-reduced-motion`: cross-fade instead of 3D flip.
- `aria-live` announces the back side and the next interval.

**`Study/Summary.vue` — results**
- Cards reviewed, accuracy, time, XP earned, next due date, 'your 3 hardest cards', CTA back to hub.

**`Study/Practice.vue` — practice**
- One question at a time or all-at-once (teacher setting on the deck, default one-at-a-time).
- MCQ / true-false rendered from card options; identification from a text input; cloze from inline blanks.
- Submit → server grades → per-question review with explanations and correct answers (only **after** submit).

### 3.4 Component inventory

```
resources/js/pages/Study/Index.vue
resources/js/pages/Study/Show.vue
resources/js/pages/Study/Review.vue
resources/js/pages/Study/Summary.vue
resources/js/pages/Study/Practice.vue
resources/js/components/study/DeckCard.vue
resources/js/components/study/Flashcard.vue
resources/js/components/study/RatingBar.vue
resources/js/components/study/SessionProgress.vue
resources/js/components/study/DeckMastery.vue
resources/js/components/study/ReviewStrip.vue
resources/js/components/study/StudyEmptyState.vue
resources/js/composables/useStudySession.ts
resources/js/composables/useStudyKeyboard.ts
resources/js/types/study.ts
```

`useStudySession.ts` owns the optimistic queue: it marks the card answered locally, POSTs, and on failure restores the card and shows a retry banner. The client never computes due dates.

---

## 4. Data model

Eight tables, all prefixed `study_`. Migrations: `2026_12_01_000001_create_study_tables.php` … or one file per table following repo convention.

### `study_decks`
| Column | Type | Notes |
| --- | --- | --- |
| id | bigint | |
| workspace_id | FK → workspaces | tenant boundary, `nullOnDelete`? no — `cascadeOnDelete` |
| admin_id | FK → users, nullable | creator audit |
| title | string(160) | |
| description | text nullable | |
| subject | string(80) nullable | free text + filter |
| status | string(16) | `draft` / `published` / `archived` |
| source_type | string(16) | `manual` / `exam` / `lesson` / `material` / `ai` |
| source_id | bigint nullable | polymorphic-by-convention, no FK |
| new_cards_per_day | unsigned tinyint default 20 | deck-level pacing |
| reviews_per_day | unsigned smallint default 100 | |
| practice_mode | string(16) default `one_by_one` | `one_by_one` / `all_at_once` |
| published_at | timestamp nullable | |
| timestamps | | |

Indexes: `(workspace_id, status)`, `(source_type, source_id)`.

### `study_deck_section`
`study_deck_id`, `section_id`, unique pair, cascade deletes. Mirrors `learning_material_section`. A deck with **no** sections is invisible to students (teacher preview only).

### `study_cards`
| Column | Type | Notes |
| --- | --- | --- |
| id | bigint | |
| study_deck_id | FK cascade | |
| type | string(16) | `basic` / `cloze` / `mcq` / `true_false` / `identification` |
| front | text | prompt |
| back | text | answer / explanation shown after flip |
| hint | string(255) nullable | |
| options | json nullable | `[{text, is_correct}]` for mcq/true_false |
| answer_text | string(255) nullable | accepted answers for identification, `|`-separated |
| tags | json nullable | `['normalization','1NF']` |
| sort_order | unsigned smallint | |
| is_active | boolean default true | soft toggle without deleting |
| timestamps | | |

Index: `(study_deck_id, sort_order)`, `(study_deck_id, is_active)`.

### `study_card_states` — one row per user × card
| Column | Type | Notes |
| --- | --- | --- |
| id | bigint | |
| user_id | FK cascade | |
| workspace_id | FK cascade | tenant-safe |
| study_deck_id | FK cascade | denormalised for queue queries |
| study_card_id | FK cascade | |
| state | string(16) | `new` / `learning` / `review` / `relearning` |
| due_at | timestamp | **indexed** |
| stability | float default 0 | days |
| difficulty | float default 5 | 1–10, drives future FSRS upgrade |
| reps | unsigned smallint default 0 | |
| lapses | unsigned smallint default 0 | |
| last_rating | unsigned tinyint nullable | 1–4 |
| last_reviewed_at | timestamp nullable | |
| elapsed_days | unsigned smallint default 0 | |
| scheduled_days | unsigned smallint default 0 | |

Unique `(user_id, study_card_id)`; index `(user_id, due_at)` and `(user_id, study_deck_id, due_at)`.

### `study_sessions`
`id, user_id, workspace_id, study_deck_id nullable, mode ('review'|'practice'), status ('active'|'completed'|'abandoned'), started_at, completed_at nullable, expires_at, cards_total, cards_answered, correct_count, xp_awarded, timestamps`.
Index `(user_id, created_at)`, `(status, expires_at)` for the cleanup command.

### `study_session_items` — the session snapshot
`id, study_session_id cascade, study_card_id cascade, position, answered_at nullable, rating nullable, is_correct nullable, response_ms nullable`.
Unique `(study_session_id, study_card_id)`. **This is the idempotency key** — a retried POST finds `answered_at` set and returns the same result.

### `study_review_logs` — append-only event log
`id, study_session_id nullable, user_id, workspace_id, study_deck_id, study_card_id, mode, rating nullable, is_correct nullable, response_ms, previous_interval_days, next_interval_days, reviewed_on (date), created_at`.
Index `(user_id, reviewed_on)`, `(study_deck_id, created_at)`, `(study_card_id, is_correct)`.

### `study_daily_awards` — XP ledger
`user_id, workspace_id, award_date, xp_amount, reviews_count, practice_awards` + unique `(user_id, award_date)`.
Mirrors `daily_xp_claims`: insertOrIgnore, conditional increment, never a second row per day.

---

## 5. Scheduling engine

`App\Services\Study\SpacedRepetitionScheduler` — **pure**, no DB, no `now()` inside:

```php
schedule(CardStateSnapshot $state, StudyRating $rating, CarbonImmutable $now): ScheduleResult
```

### Rating effects

| Rating | New card | Learning / relearning | Review card | Ease |
| --- | --- | --- | --- | --- |
| Again (1) | 1d, learning, re-queued this session (+10 min) | 1d (+10 min requeue) | `max(1, round(prev * 0.5))`, lapses+1, relearning | −0.20 |
| Hard (2) | 1d | next step | `max(1, round(prev * 1.2))` | −0.15 |
| Good (3) | 3d | +1 step | `round(prev * ease)` | — |
| Easy (4) | 5d | graduate | `round(prev * ease * 1.3)` | +0.15 |

Constants (config `config/study.php`): ease start `2.5`, ease clamp `[1.3, 2.8]`, interval clamp `[1, 365]`, learning steps `[0, 1, 3]` days, mastery threshold `21` days.

Graduation: interval ≥ 21 days ⇒ counted as **mastered** in analytics.

### Why SM-2+ and not FSRS now
FSRS is better but needs per-user parameter fitting and review history to beat a tuned SM-2 on a cold start. The service is pure and versioned so FSRS v5 can replace it behind the same interface (`StudySchedulerContract`, selected by `config('study.scheduler')`) once a semester of logs exists.

### Determinism rules
- All comparisons in UTC; `due_at` stored UTC; `reviewed_on` derived in app timezone for day caps.
- Scheduler returns new state + `due_at`; it never writes.
- Table-driven unit tests pin every rating transition (no 'roughly' assertions).

---

## 6. Backend

### 6.1 Services (`app/Services/Study/`)

| Class | Responsibility |
| --- | --- |
| `SpacedRepetitionScheduler` | Pure SM-2+ math (above). |
| `StudyQueueService` | Build the queue: due reviews (due_at ≤ now), new cards (no state), caps from deck config and today's log counts. Returns card ids in a stable order (due_at, then deck, then sort_order). |
| `StudySessionService` | Start session (+ snapshot items), resume, grade one card (transaction: log → state → item → XP), complete/abandon, expiry cleanup. |
| `StudyPracticeService` | Build practice items, grade a submitted attempt server-side, log results, never mutate SRS state. |
| `StudyXpService` | Daily ledger, cap enforcement, XP grant + section/season mirror + history row. |
| `StudyAnalyticsService` | Student + deck aggregates (queries in §9). |
| `StudyCardFactory` | Map a source (`ExamPart`, `Lesson`, material) to cards; enforces the answer-key guard. |
| `StudyDeckImporter` | CSV parse/validate/upsert (native `fgetcsv`, no new dependency). |
| `StudyDeckPolicy` (Policies/) | View/start rules by section + workspace + status. |

### 6.2 Controllers

`StudyHubController`, `StudyDeckController`, `StudySessionController`, `StudyPracticeController`, plus `Api\Study\ReviewController` and `Api\Study\QueueController`. Thin: validate → service → Inertia or JSON. Form Requests: `StoreReviewRequest`, `SubmitPracticeRequest`, `StartSessionRequest`.

### 6.3 The grade-one-card transaction

```php
return DB::transaction(function () use ($session, $item, $rating, $responseMs) {
    $item = StudySessionItem::whereKey($item->id)->lockForUpdate()->firstOrFail();
    if ($item->answered_at !== null) {            // idempotent replay
        return $this->resultFor($item);
    }
    $state = StudyCardState::firstOrNew([...]);  // row exists → lock via update
    $result = $this->scheduler->schedule($state->snapshot(), $rating, now()->toImmutable());
    $state->fill($result->stateAttributes())->save();
    $item->markAnswered($rating, $result, $responseMs);
    $this->logs->record($session, $item, $state, $result);
    $this->xp->grantForReview($session->user, $session, $state);
    return $this->resultFor($item);
});
```

Notes: `grantForReview` is a no-op once the daily cap is hit, so extra reviews still schedule but do not pay. The response returns the new due date + interval + xp gained, so the client never guesses.

### 6.4 Validation & abuse rules

- `rating` must be 1–4; `response_ms` integer 0–3,600,000.
- Card must belong to the session and be unanswered.
- Session must be `active`, owned by the user, not expired (2h), and its deck still `published` (existing sessions finish; new ones are blocked).
- Practice answers are graded **only** on submit; the payload before submit contains no `is_correct`, no `back`, no explanations.
- Admins get a read-only preview (`?preview=1`) that renders cards but refuses to POST.

### 6.5 Query budgets

| Endpoint | Budget | Shape |
| --- | --- | --- |
| `/study` | ≤ 6 | decks (with section ids) + one grouped state aggregate + 7-day log aggregate + streak + today counts + settings |
| start session | ≤ 8 | due ids, new ids, `insert` session, `insertMany` items |
| grade card | 1 transaction, ≤ 7 statements | above |
| practice submit | ≤ 6 | items + cards + insert logs + session update |

All counts use SQL `groupBy`/`selectRaw`; no `->count()` inside loops, no `withCount` over user state without a filter.

---

## 7. Admin authoring (Filament)

`app/Filament/Resources/StudyDecks/` — nav group **Academics**, sort 3, icon `heroicon-o-rectangle-stack`.

- `StudyDeckResource` + `Schemas/StudyDeckForm` (title, subject, description, sections multi-select, pacing, practice mode, status) + `Tables/StudyDecksTable` (cards count, due learners, status, source) + `Pages/{List,Create,Edit}`.
- `CardsRelationManager`: table of cards with drag `sort_order`, inline create/edit modal, bulk activate/deactivate/move, search by front text.
- Header actions: **Publish / Unpublish / Archive**, **Duplicate**, **Preview as student** (opens `/study/decks/{id}` with an admin bypass; read-only), **Import CSV**, **Build from exam**.
- CSV: `front,back,type,options,answer,tags` — options as `A|B|C` with `*` marking the correct one (documented in the modal). Validation reports row numbers; import is all-or-nothing inside a transaction.
- **Build from exam** modal: exam picker (only exams where `status !== 'published'` **or** `hasEnded()`), optional part filter. On confirm: `StudyCardFactory::fromExam()` creates a draft deck targeting the exam's sections. While an exam is open the action is disabled with an explicit message — leaking a live answer key is the worst possible bug here.
- Per-deck analytics page (P2): completion, retention, hardest cards, per-section breakdown.
- Optional widget: 'Study activity today' (reviews, active students, cards due) on the admin dashboard.

---

## 8. Gamification integration

| Rule | Value |
| --- | --- |
| XP per reviewed card | 1 |
| Daily review XP cap | 40 |
| Practice completion | 10 XP, max 2 practice awards/day |
| Anti-farm | first rating per card per day pays; re-review same card same day pays 0 |
| History reason | `Study Review` / `Practice Session` (so XP history renders correctly) |
| Streak | no separate award — `StreakService` already counts the day as active via the dashboard; confirm `activityDates` picks up review logs or add a study activity source (P5 detail) |
| Badges | optional hooks in `BadgeAwardService` (e.g. 7-day study streak), P5 |

**Ledger discipline:**
```
insertOrIgnore(study_daily_awards, user_id, award_date, xp=0, ...)
UPDATE ... SET xp_amount = xp_amount + :delta WHERE user_id=... AND xp_amount + :delta <= :cap
```
If 0 rows updated → no XP, no history, no mirror. Otherwise mirror to every enrolled section + active season exactly like `ClaimXpService::mirrorIntoSections`, wrapped in `GamificationSyncContext::withoutAutomaticHistory` where needed, then one `recordGamificationHistory` row.

**Parity test:** student's section leaderboard delta must equal the XP granted — this is the regression that catches double-awarding.

---

## 9. Analytics

**Student (`StudyAnalyticsService::forUser`)**
- `due_forecast`: 7 buckets of `count(states where due_at between day boundaries)`.
- `retention_30d`: `sum(is_correct)/count(*)` over practice + typed reviews.
- `mastery`: `count(interval >= 21) / count(cards)`, per deck and overall.
- `streak_days`: distinct `reviewed_on` runs.
- `hardest_cards`: top 5 by lapses in the last 30 days.

**Teacher (`forDeck`)**
- active learners (distinct users with a review in 14 days), reviews/learner, % cards mastered.
- `problem_cards`: cards ordered by `lapses / reviews` desc (min 5 reviews).
- per-section split for targeted reteaching.
- Cached 10 minutes per deck (`Cache::remember("study:deck:{id}:analytics", ...)`), invalidated on publish and on deck edits.

No new chart library: use small CSS bars/SVG sparklines consistent with `SeasonProgressBand` and the dashboard heatmap.

---

## 10. AI generation (P2)

`GenerateStudyDeckJob(deck_id, source_type, source_id, count)`
1. Guard budget: `AiBudgetManager::reserve()` — same path as `AiQuestionGeneratorService`.
2. Provider: `AiSdkProviderService` (existing failover chain).
3. Structured output: `[{front, back, hint?, type, options?, answer?}]`, max `count` cards.
4. Save as **draft** deck (`source_type: ai`), never auto-published; teacher reviews in Filament.
5. Failure → deck stays draft, admin notification via existing `AdminNotificationService`.

Prompt rules: one fact per card, no yes/no fronts, answers ≤ 40 words, language matches source material, never invent numbers.

---

## 11. Security & integrity checklist

- [ ] `StudyDeckPolicy::view` checks: published, workspace match (global scope), section overlap with the student's sections.
- [ ] Cross-workspace deck id → 404, not 403 (no existence leak).
- [ ] `page:study` gating covers every page and API route.
- [ ] Review state writes only via `StudySessionService`; no mass assignment of `due_at`.
- [ ] Idempotent grading via `study_session_items.answered_at`; XP via daily ledger.
- [ ] Practice payload strips `is_correct`, `back`, `explanation`, `answer_text` before submit.
- [ ] Exam→deck generation blocked while the exam accepts submissions.
- [ ] Rate limit `study` (120/min) and `study-practice` (30/min).
- [ ] Mass-assignment: `$fillable` excludes computed scheduling fields.
- [ ] Session expiry command (`study:prune-sessions`) marks stale sessions `abandoned`; optional 90-day log retention.
- [ ] No card HTML rendered with `v-html`; use `marked` (already a dependency) only for teacher-authored rich text, sanitized through the existing pipeline (`dompurify` is installed).

---

## 12. Testing strategy

| Test | Asserts |
| --- | --- |
| `tests/Unit/Study/SpacedRepetitionSchedulerTest.php` | Every rating × state transition, interval/ease clamps, 10-min requeue, mastery threshold, DST-safe dates |
| `tests/Unit/Study/StudyCardFactoryTest.php` | MCQ/true-false/identification/enumeration mapping, essay+ matching skipped, no points/xp fields, correct answer never on the front |
| `tests/Unit/Study/StudyDeckImporterTest.php` | CSV happy path, quoted commas, bad rows rejected atomically, options marker parsing |
| `tests/Feature/StudyHubTest.php` | Auth + verified, section visibility, unpublished hidden, other-workspace 404, disabled page returns 423 Inertia page, admin bypass |
| `tests/Feature/StudyReviewFlowTest.php` | Start → 4 ratings → state transitions, session snapshot survives refresh, replay is idempotent, completing twice is safe, expired session rejected |
| `tests/Feature/StudyPracticeTest.php` | MCQ + identification grading, answer key absent pre-submit, attempt logged, SRS state untouched |
| `tests/Feature/StudyXpTest.php` | 1 XP/card, cap at 40/day, no second award for the same card/day, section + season mirror, leaderboard parity, history reason |
| `tests/Feature/AdminStudyDeckTest.php` | Filament CRUD, publish, CSV import, exam import refused while exam open, import from a closed exam succeeds |
| `tests/Feature/StudyWorkspaceIsolationTest.php` | Deck/card/state queries never cross workspaces |
| Existing suites to update | `AdminSidebarOrganizationTest` (nav), any `StudentPageRegistry` snapshot test, `SuperAdminPageAccessTest` if it iterates all pages |

Commands: `php artisan test --compact --filter=Study`, then `vendor/bin/pint --dirty --format agent`, `php artisan wayfinder:generate`, `npm run build`.

---

## 13. Roadmap

| Phase | Deliverable | Est. | Done when |
| --- | --- | --- | --- |
| **1. Foundations** | 8 migrations, 6 models, scheduler, ratings enum, factory tests | 3d | Scheduler unit suite green; factories create decks/cards/states |
| **2. Authoring** | Filament resource + relation manager + CSV import + publish + preview | 3d | A teacher can create and publish a deck end-to-end in Filament |
| **3. Student core** | Registry + sidebar + hub + deck page + session service + player | 4d | A student reviews 20 cards, refreshes mid-session, and resumes exactly where they left off |
| **4. Practice** | Practice service + page + grading + results view | 2d | MCQ and typed answers grade server-side; no answer leakage (test) |
| **5. Gamification** | Daily XP ledger + history + dashboard card + activity-hub tab | 2d | XP cap and parity tests pass; dashboard shows due count |
| **6. Analytics** | Student panel + teacher deck analytics + hardest cards | 2d | Deferred analytics loads < 300ms on a 5k-card deck |
| **7. Content at scale** | Build-from-exam, lesson/material linking, AI generation, Echo explain | 3d | Teacher ships a 40-card deck from a past exam in < 1 min |
| **8. Hardening** | Pruning command, caching, a11y audit, mobile pass, rollout flag | 2d | Lighthouse a11y ≥ 95, page-gate kill switch verified |

**v2.0 ships after phase 5 (≈ 14 days).** Phases 6–8 are the 'and more' layer and can ship weekly after.

### Build status

| Phase | Status | Notes |
| --- | --- | --- |
| 1. Foundations | **Done** | 8 tables migrated; models, enums, factories, scheduler contract + SM-2+ implementation, workspace scoping. 21 tests. |
| 2. Authoring | **Done** | Filament **Study Decks** resource (Academics, sort 4) with cards relation manager, publish status, per-deck daily limits, student preview, all-or-nothing CSV import, and build-from-exam guarded against live exams. |
| 3. Student pillar | **Done** | Student page key `study` (sidebar + mobile dock), `/study` hub, deck page, one-pass review session with SM-2+ scheduling, Again re-queues to the end of the session, keyboard shortcuts, session summary. `StudySessionService` owns queueing/answering; 12 feature tests + 13 scheduler unit tests. |
| 4. Practice | **Done** | Practice pool = auto-graded cards only (multiple choice, true / false, identification). Server-side grading reuses `AnswerNormalizer`, never mutates SRS state, stores per-item correctness on the session, and only ships the answer key after submit. True / false cards fall back to a True / False pair when authored without options. Practice sessions are rejected by the review player (404) and never offered as "Continue"; the deck CTA shows the practice question count, capped at 30. 11 feature tests cover grading, leakage, privacy, mode isolation and idempotent resubmit. Practice XP wiring lands with Phase 5. |
| 5. Gamification | **Done** | Daily ledger (`study_daily_awards`), 1 XP per first review/card/day capped at 40, 10 XP per practice capped at 2/day, section and season mirrors, one history row per award. Dashboard "Today's review" card and Activity Hub Study tab share `StudyOverviewService`. |
| 6. Analytics | **Done** | 7-day forecast, long-term mastery, study streak on `/study`, and teacher Deck Insights ranked by `Again` ratings and lapses first. |
| 7. Content at scale | **Done** | Build from closed exam (with Exam Sets + Fill-in-the-Blanks), Lesson & Library Material linking, AI draft deck generation (`GenerateStudyDeckJob` + `GenerateAiDeckAction`), Echo `StudyTool` + `PlatformKnowledge`, and "Explain with Echo" in-context tutoring. |
| 8. Hardening | **Done** | Scheduled `study:prune-sessions` command (with optional `--prune-logs`), 10-minute `StudyDeckAnalytics` caching with automatic invalidation, page-gate kill switch, rate limiters, `Escape` shortcut, ARIA progressbars, and reduced-motion polish. |

---

## 14. Risks

| Risk | Impact | Mitigation |
| --- | --- | --- |
| Answer key leaks from a live exam | Academic integrity failure | Hard guard in `StudyCardFactory` + disabled action + test |
| XP inflation distorts leaderboards | Trust damage | Daily cap, ledger, parity test; study XP excluded from season when teacher disables |
| SRS feels like homework | Low adoption | 20-new/day default, session summary, teacher-assigned decks later |
| Review log growth | DB bloat | Date indexes, 90-day retention option, aggregate into `study_deck_stats` if needed |
| Content quality (thin/bad cards) | No learning gain | Draft state, AI output never auto-publishes, teacher preview, hardest-card report |
| Scope creep into a full LMS | Missed delivery | Non-goals list in §2.3; v2.0 cut line after phase 5 |
| Workspace/Octane mistakes | Data leaks | Trait + isolation tests; services stateless; queue payload verified |

---

## 15. Decisions taken (and what I need from you)

**Defaults I have assumed — say the word to change any of them:**

1. **Name/surface:** the pillar is called **Study** at `/study`; decks are 'decks', cards are 'cards'. (Alternative: 'Practice'.)
2. **Who authors decks:** teachers/admins first; student personal decks deferred to P3.
3. **Scope of v2.0:** SRS + practice + XP. Analytics/AI are follow-on phases.
4. **Practice grading reuses exam matchers**, so behavior is identical to real exams.
5. **XP:** 1/card, 40/day cap, 10 per practice completion.

**Open questions that change the plan:**

1. Should study XP count toward the **season leaderboard** (same as daily claims) or only a separate study streak? *(default: same path, capped)*
2. Should decks be **assigned** with a due date before an exam, or always open? *(default: always open; assignment in P3)*
3. Do you want **students** to create private decks in v2.0? *(default: no — teacher content only)*
4. Is **offline/PWA review** a real requirement for your students' devices? *(default: no)*
5. Which subject area should pilot first — BSIT college or senior high? *(affects seed content, not architecture)*

---

## 16. First commit checklist (phase 1)

```
app/Enums/StudyCardType.php
app/Enums/StudyRating.php
app/Enums/StudyDeckStatus.php
app/Models/StudyDeck.php            (BelongsToWorkspace, HasFactory)
app/Models/StudyCard.php
app/Models/StudyCardState.php
app/Models/StudySession.php
app/Models/StudySessionItem.php
app/Models/StudyReviewLog.php
app/Models/StudyDailyAward.php
app/Services/Study/SpacedRepetitionScheduler.php
app/Services/Study/StudyCardFactory.php
config/study.php
database/migrations/2026_12_01_00000{1..8}_create_study_*_table.php
database/factories/StudyDeckFactory.php
database/factories/StudyCardFactory.php
tests/Unit/Study/SpacedRepetitionSchedulerTest.php
tests/Unit/Study/StudyCardFactoryTest.php
```

Follow the repo rules while building: `php artisan make:*` with `--no-interaction`, factories for tests, Pest feature tests, `vendor/bin/pint --dirty --format agent` before finishing, and `record-rule` for any non-obvious decision that survives review.
