# Study Redesign Plan

Goal: bring the LARPR look to Study, add a short setup flow on first open, and rebuild the course page like the "AI Engineer: RAG to agents" roadmap page.

This plan is based on the code in this repo and on the LARPR screens captured in `LARPR_ONBOARDING_AUDIT.md`.

---

## 1. What the app has today

### Study hub — `resources/js/pages/Study/Index.vue`

- Route `GET /study` → `StudyController@index`.
- Props: `courses`, `resume`, `decks`, `subjects`, `categories`, `filters`, `totals`, `forecast`, `mastery`, `streak`, `certificates_count`.
- Layout: header (Fox mascot, "Study" title, streak and mastery chips, Certificates, How it works, Tour), then two hero cards (resume course with ring, today's recall with 7-day bars), then the course grid, then the deck list.
- Wrapped in `AppLayout` with breadcrumbs. Styled with `student-ui` + `surface-card` + Tailwind.
- Already has `study-welcome` (a 6-slide showcase modal) and a 3-step `OnboardingTour` ("study", "study-today", "study-courses").

### Course page — `resources/js/pages/Courses/Show.vue`

- Route `GET /courses/{course}` → `CourseController@show`.
- Props: `course` (id, uuid, name, description, cover_photo, totals, progress, certificateStatus, certificateId, enforceSequence), `modules[]` (with `lessons[]`: completed, locked, quizScore, hasQuiz, estimatedMinutes), `decks[]`.
- Layout: back link, a flat white hero with ring + chips + progress strip + CTA, "Course Syllabus" module accordions with a step spine, then a practice-deck grid.

### Deck page — `resources/js/pages/Study/Show.vue`

- Route `GET /study/decks/{deck}` → `StudyController@show`.
- Props: `deck`, `counts`, `mastery` (new/learning/young/mature), `cards`, `cards_meta`, session ids, `practice_count`, `expired`, `empty`.
- It already computes a `pathSteps` list (Read lesson → Learn → Review → Practice → Master it) in the client.

### Pieces to reuse

| Need | Existing piece |
| --- | --- |
| Question flow with progress + back/continue | none; model on `StudentV2WelcomeModal.vue` and the `OnboardingTour` step model |
| "Never show again" for the setup | `resources/js/lib/onboarding.ts` (`getTourStatus` / `setTourStatus`) + `OnboardingController` allow-list |
| Hold-to-confirm button | none in `components/ui`; new component |
| Base UI pieces | `resources/js/components/ui`: `button`, `card`, `progress`, `collapsible`, `dialog`, `badge`, `separator` — use these before writing new primitives |
| Warm palette | `resources/css/app.css` `@theme`: background `#f5f0e8`, card `#faf7f2`, border `#e0dbd3`, brand `#d97757` |
| Daily limits | `config/study.php` (`new_cards` 20, `reviews` 100) and `StudyDailyLimits` (deck columns `new_cards_per_day`, `reviews_per_day`) |
| Per-user prefs storage | `users.onboarding_tours` (json) exists; no study-prefs column yet |

Brand `#d97757` is already a warm terracotta, close to LARPR orange `#e96e3a`. Do not paste LARPR hex values into components. Add two tokens and use them.

---

## 2. Design language to carry over

| LARPR | This app |
| --- | --- |
| Cream page `#f2f1ee` | `bg-background` `#f5f0e8` |
| White card, 22px radius | `surface-card` (already 20px radius) |
| Orange primary `#e96e3a` | `bg-brand` `#d97757` |
| Pale orange hero `#ffe6db` | new `--color-brand-soft` `#fbeee7` (dark: `#2a1d18`) |
| Deep orange text `#d35722` | new `--color-brand-strong` `#c05a38` (dark: `#f0a184`) |
| Ink `#0a0a0a`, muted `#737373` | `text-foreground`, `text-muted-foreground` |
| Mono eyebrow, 11px, 0.14em | existing pattern `text-[10px] font-semibold tracking-[0.14em] uppercase` — reuse, do not add a class |
| Display title, 700–800, tight | `font-semibold tracking-tight`, larger sizes on the hero only |
| White pill chips with icon | `rounded-full bg-card px-3 py-1.5 text-xs font-semibold` + lucide icon |
| Segmented progress bar | a flex row of `h-1.5 flex-1 rounded` blocks |
| Split hero (pale left, deeper right) | grid `lg:grid-cols-2`, left content, right `bg-brand-soft` art panel |
| Step rows with type label, number, minutes, locked note | path cards (below) |

Also carry over these behaviour rules from the audit:

- One question per screen, footer with Back (left) and Continue (right).
- Continue is disabled until the question has an answer.
- Step counter "Step N of 5" plus a segmented bar.
- Short enter animation on each step. Buttons scale to 0.97 on press.

---

## 3. Part A — Study setup flow (5 steps, no name)

Show it as a full-screen overlay on `/study` the first time, and again from "How it works" → Replay setup.

| Step | Question | Input | Default |
| --- | --- | --- | --- |
| 1 | What do you want to get out of Study? | multi-select: Pass my exams · Keep up in class · Master my flashcards · Earn a certificate | none (Continue disabled) |
| 2 | Which subjects matter most? | multi-select from real `subjects` on the student's visible decks, plus "All subjects". Skipped when the student has no subjects. | All subjects |
| 3 | Where are you today? | single-select: Just starting · Getting there · Confident | Just starting |
| 4 | How much time each day? | 3-value slider: 5 / 10 / 20 min, shown as "Light / Regular / Focused" | 10 min |
| 5 | Your plan | read-only summary (goal, subjects, level, daily minutes, forward plan line), then hold the dark button for 1.6s: "Hold to start studying" → label changes to "Let's go!" and the flow closes | — |

Rules:

- The daily-minutes choice caps how many new cards are offered per day: 5 → 5, 10 → 10, 20 → 20. It never raises the deck limit, it only lowers it.
- Step 2 must only offer subjects that exist for this student. No made-up subjects.
- Skip link on every step ("Skip for now") writes `skipped`, so the flow does not nag.
- Hold button: 1600ms, a fill runs across the button, a ring pulse on completion. Early release resets and shows "Hold a little longer".
- After step 5 closes, the study hub shows a small "Your plan" chip row (subject filter preselected + daily minutes), with a link to change it.

### Backend

1. Migration `add_study_preferences_to_users_table`: `json('study_preferences')->nullable()`.
   Cast in `User::casts()` as `array`.
2. `app/Support/StudyPreferences.php`: read, normalise and write `{goals: string[], subjects: string[], level: string, daily_minutes: int, completed_at: string|null}`. Whitelist every value.
3. `app/Http/Controllers/StudySetupController.php@store`: validate, save prefs, `markOnboardingTour('study-setup', 'done')`, return `back()`.
4. `routes/web.php`: `POST study/setup` inside the student group, name `study.setup.store`.
5. Add `'study-setup'` to `OnboardingController::ALLOWED_TOURS`.
6. `StudyDailyLimits`: new-card limit becomes `min(deck limit, prefs.daily_minutes)` when a pref exists. Review limit stays as is.
7. `StudyController@index`: pass `setup` = `{needed: bool, prefs: {...}|null, subjects: string[]}`. `needed` is true when the tour is unresolved. When the request has no `subject` query and a pref exists, apply the preferred subjects to the deck query.

### Frontend

- `resources/js/components/study/StudySetupFlow.vue` — the 5-step overlay. Props: `open`, `subjects`, `prefs`. Emits `finish`, `skip`.
- `resources/js/components/study/HoldToConfirmButton.vue` — 1600ms hold, keyboard support (Space/Enter hold), progress fill, early-release message.
- `Study/Index.vue` — mount the flow when `setup.needed`, wire Replay setup, show the plan chips.

---

## 4. Part B — Course page in the RAG-to-agents style

Rebuild `Courses/Show.vue` template only. The props are almost enough; add `nextLesson`, `totalMinutes` and `lessonCount` in `CourseController@show`.

### Structure

1. Back link: `‹ Study hub`.
2. **Hero panel**, one card with two halves:
   - Left, `bg-background` or card white: eyebrow `MODULE COUNT · CERTIFICATE STATUS` (mono caps), the course name as the display title (`text-3xl sm:text-5xl font-extrabold tracking-tight`), the description, then three white chips: `N modules`, `M lessons`, `X min` (real numbers only). Then `Not started yet` / `{progress}% complete` with the segmented progress bar, the orange CTA (`Start course` / `Continue`, or `View certificate`), and the line `Next: {next lesson title}`.
   - Right, `bg-brand-soft`: the course cover photo (`object-cover`, inset, rounded) when it exists; otherwise the existing initials block plus a lucide `GraduationCap`, larger. Small decorative dots as in LARPR, CSS only, no images.
3. **Your path**: heading, caption "Do the modules in order. Each one unlocks the next.", then one path card per module:
   - Top row: type label (`MODULE`), `STEP n`, lesson count, total minutes.
   - Module title, description, `{done}/{total} lessons` with a thin progress line.
   - Open module → lessons as compact rows: number or tick, title, minutes, quiz score, `Locked` note from the real `locked` flag, `Up next` chip on `nextLesson`.
   - Keep the current accordion behaviour (`isModuleExpanded`), but move it inside the path card.
4. **Right rail** (`lg:col-span-4`, sticky on desktop, stacked on mobile):
   - `What you'll cover`: the module titles (real data). Do **not** write outcome claims the course does not have. If an admin `learning_outcomes` field is wanted, that is a separate phase (see 6).
   - `CERTIFICATE`: course name, current status text, and the same 80%-style rule the app already states if one exists; otherwise show the real `certificateStatus` text only.
   - `How each step works`: Lessons, Quizzes, Flashcards, Practice drills — matching what the course actually contains.

### Deck page (`Study/Show.vue`), same shell

Use the same hero + path pattern with the mastery buckets as progress, and keep the existing "Read lesson → Learn → Review → Practice → Master it" order. The single CTA follows `pathAction` as it does today. This keeps deck and course pages visually consistent.

### Shared components

- `resources/js/components/study/PathHero.vue` — split hero. Slots for left content and right art.
- `resources/js/components/study/PathSteps.vue` — the step card list (used by module cards and by deck path).
- `resources/js/components/study/PathRail.vue` — the three rail blocks, slot-driven so course and deck pages pass their own content.

---

## 5. Style, motion and CSS

Add to `resources/css/app.css` only:

```css
--color-brand-soft: #fbeee7;
--color-brand-strong: #c05a38;
```

and their `.dark` values (`#2a1d18`, `#f0a184`).

Motion, all with `motion-reduce` guards:

| Element | Motion |
| --- | --- |
| Setup step change | 240ms translateY(8px)+fade, `cubic-bezier(.23,1,.32,1)`, fill-mode `backwards` (see `.ai/rules/js.md`) |
| Option chip press | `active:scale-[0.97]` |
| Step progress fill | width 200ms ease-out; instant when reduced motion |
| Hold button fill | `transform: scaleX()` over 1600ms linear |
| Path card hover | `translateY(-3px)` + shadow 200ms |
| Hero art | `group-hover:scale-[1.02]` 300ms |

The hold fill must still run on low-end devices. The `html[data-low-end]` guard in `app.css` kills every duration, so add only the hold fill to that rule's `:not()` list (see `.ai/rules/css.md`). Do not add anything to the `revert` block.

Dark mode: every new colour must come from tokens. The peach hero uses `bg-brand-soft`, which has a dark value. Never hardcode `#ffe6db`.

---

## 6. Phases

| Phase | Work | Files |
| --- | --- | --- |
| 1 | Setup flow storage + endpoint + gating | migration, `StudyPreferences`, `StudySetupController`, `routes/web.php`, `OnboardingController`, `User`, `StudyDailyLimits` |
| 2 | Setup flow UI + hold button | `StudySetupFlow.vue`, `HoldToConfirmButton.vue`, `Study/Index.vue` |
| 3 | Course page rebuild | `Courses/Show.vue`, `CourseController@show`, `PathHero.vue`, `PathSteps.vue`, `PathRail.vue` |
| 4 | Deck page match | `Study/Show.vue` reuses the shared components |
| 5 | Polish: dark mode, mobile, reduced motion, replay links | `app.css`, both pages |

Optional later: `courses.learning_outcomes` (admin JSON) so the rail can show real outcomes instead of module titles.

---

## 7. Tests

Pest feature tests (`php artisan make:test --pest ...`):

- `StudySetupTest`: stores valid prefs, rejects unknown values, marks the tour done, does not store junk in `onboarding_tours`.
- `StudyDailyLimitsTest`: 5-min pref caps new cards at 5, never above the deck limit, no pref keeps the config default.
- `StudyHubSetupPropTest`: `setup.needed` is true before setup and false after; preferred subjects filter the deck list.
- Update `tests/Feature/Study/CourseToStudyEndToEndFlowTest.php` if the course page text changes.

JS: `vitest` for the setup reducer if step logic goes into a composable; keep it out of the component if possible.

Checks before finishing: `composer run dev` is not needed; run `npm run types:check`, `npm run build`, `vendor/bin/pint --dirty --format agent`, `php artisan test --compact` for the touched tests. Then open `/study` and one course page in the browser and look at them.

---

## 8. Risks and rules to hold

- **No invented data.** Outcomes, durations and learner counts must come from the database. Chips show only `modules`, `lessons` and minutes.
- **One extra question is not free.** Five steps is already the user's limit. Do not add a sixth.
- **Name is not asked.** The flow starts at goal, not at a welcome/name screen.
- **Do not remove the existing tour.** `study-welcome` showcase and the 3-step tour stay; the setup flow is separate and gated by its own id.
- **Dark mode and low-end devices** are easy to break with a light-only design. Test both.
- **Never mix `@php(...)` with `@endphp` blocks** (`.ai/rules/views.md`) — not relevant here unless a Blade partial is added.
- **Reuse components before writing new ones** (`AGENTS.md`). Check `resources/js/components/ui` for anything that already does chips, progress or accordions.
- **Every change gets a test** that covers it (`AGENTS.md`).
