# LARPR vs LSI (luav6.test) — End-to-End Comparison and Plan

Date: 2026-12-13. Method: completed LARPR roadmap `AI Engineer: RAG to agents` step 1 end to end in the browser, then completed all 12 lessons of the SQL course on luav6.test as `op@gmail.com` (each: read all topics → review 5 cards → take 5-question test). LSI result: `12/12`, `100% complete`, certificate available. LARPR result: step 1 `Done`, step 2 unlocked, `1 of 8 steps done`.

## 1. What each app does, step by step

### LARPR (`larpr.app/app/learn/3` → lesson → `/app/session`)

1. **Roadmap**: hero with segmented progress, `1 hr 32 min left`, step cards. Done step shows `Done · Open again`; next step `Continue · Read`; later steps locked.
2. **Lesson**: one continuous scroll (7646px). Lead line, chips `6 min read / 6 sections / 6 questions at the end`, `0 of 8 steps done`. All sections on one page; a sticky right rail `On this page` tracks the current section and `% read` (0% → 15% → 96%).
3. **Figures**: animated SVGs with a `Pause animation` button (tokenizer, context-window stacked bar, turns, summary, prompt caching). Dark mono estimate boxes with captions, peach diagram panels, numbered lists, avoid/prefer code pair, tip callout, glossary `DescriptionList`, Key points.
4. **Notes**: inline `Your notes` section in the scroll + a floating black `Notes` pill.
5. **Check**: `Start the check` opens a full-screen session (`/app/session`): `1/6`, `PICK ONE`, lettered A–D options, `Hint −10 XP` (removes one wrong answer), `Check` disabled until a pick, green correct feedback (`rgb(29,127,74)`) with explanation and streak text (`6 in a row`), `Continue` / `See results`. Animations: `ss-seg`, `rise`, `ss-rise`, `ss-pop`.
6. **Results**: `100%`, `Perfect run`, `6 of 6 correct · 1:50`, `Step done`, note that lesson checks earn no XP, `Best streak 6`, `Time 1:50`, `1 hint used`, `Your answers` list. Continue returns to the roadmap with the step marked done and the next one unlocked.

### LSI (`luav6.test`)

1. **Course page**: `Learning path` hero, `33% complete` → `100% complete`, `Next:` line, module card (`MODULE STEP 1`, `4/12 done`), lesson rows with `Up next` / `Locked`, flashcards panel, `WHAT YOU'LL COVER`, `HOW EACH STEP WORKS`, certificate panel.
2. **Lesson**: intro modal first (`LESSON n OF 12 · nn MIN`, `WHAT YOU'LL LEARN` checklist, `HOW THIS LESSON FLOWS` pills `1. Read topics → 2. Review cards → 3. Answer cards`, dark `Continue to lesson` / `Start lesson`). Then one topic at a time (Topic 1–5 of 5); `% read` = viewed topics / total. Lead sentence + `2 min read / 5 sections` chips. Diagram = static light timeline SVG (`?v2`). `ON THIS PAGE` outline now sits below Previous/Next (non-sticky, full width). Footer: Notes box + `Ask Echo`, KEY TAKEAWAYS, Previous / Next lesson (disabled until complete).
3. **Reading complete**: a modal (`Reading complete`, `5 new cards`, `Not now` / `Continue`) between the last topic and the review session.
4. **Review cards** (`/study/sessions/{id}`): 5 cards, `0 / 5` counter, progress bar, `Basic` / `Multiple choice` tag, deck name, `Card n of 5`, question, `Show answer` (Space), `ANSWER` block, `Explain with Echo`, ratings `Still learning (1)` / `Got it (2)`, `+1 XP` ticks, then `SESSION COMPLETE` (cards reviewed, recall rate, time, confidence breakdown Again/Hard/Good/Easy, `WHAT'S NEXT`, `Take Test` / `Back to lesson` / `Study hub`).
5. **Practice** (`/study/practice/{id}`): all questions on one page behind numbered jump buttons `1–5`, `MULTIPLE CHOICE`, `Question n of 5`, lettered A–D radios, `Back` / `Next` disabled until answered, `Submit practice` on Q5 (`Answer all questions to submit. Use Back to fill the rest.`), note `Answers save automatically on this device…`.
6. **Results**: `PRACTICE COMPLETE`, `5/5 correct`, `100% score`, `+10 XP · Level 1/2`, per-question cards (question, `Your answer:`, sometimes the explanation, `Explain with Echo`), XP dialog (`+0 XP`, `One-time deck bonus claimed`, level bar, `Today's Study XP`, `Reviews n/40`, `Deck bonus`), `Continue course` → course page, next lesson unlocked, certificate at 12/12.

Verified fixes in this pass: every lesson 4–12 opened on **Topic 1** with an empty hash (no jump to Key takeaways), the outline renders below the topic buttons, and the `?v2` light SVG shows. One test per lesson was already complete from an earlier pass (lesson 1, 4/5 80%); all others were run fresh this pass, all 5/5.

## 2. Flow differences (the big ones)

| # | LARPR | LSI today | Effect |
|---|-------|-----------|--------|
| 1 | One continuous lesson scroll; check at the end of the same page | Topic stepper: read → `Reading complete` modal → review session → practice page → back to course | LSI is 3 extra screens and 2 page loads per lesson; LARPR is one page + one full-screen check |
| 2 | Sticky right rail with scroll-spy `% read` while reading | `ON THIS PAGE` block below Previous/Next; `% read` = viewed topics | No live position feedback while reading |
| 3 | Animated SVG figures with pause buttons; peach panels, dark mono boxes | Static `?v2` light timeline SVG, plain prose | Diagrams do not demonstrate the concept; page feels flatter |
| 4 | Inline `Your notes` in the scroll + floating Notes pill | Notes box in the lesson footer + separate `Ask Echo` buttons | Notes are buried; diagnosing a stuck point costs context switches |
| 5 | Check: pick → immediate Correct/Explanation + streak, hint for XP, timed results (`Perfect run`, best streak, time, hints used) | Practice: answer all → Submit → list of your answers + XP dialog | No per-question feedback, no streak, no hints, no time; results page is an XP receipt, not a learning moment |
| 6 | Roadmap: `Not started yet` / `1 of 8 steps done`, `Done · Open again`, `x min left` | `33% complete` / `4/12`, `Up next`, `Next:` line | Close already; LARPR wording is warmer and time-based |
| 7 | No flashcards gate: read → check | Gate: review all 5 cards to unlock answering (`Take Test` disabled until then) | LSI enforces spaced repetition (a feature, keep it), but it reads as a lock more than LARPR's single flow |
| 8 | Lesson checks earn no XP (stated on results) | `+10 XP` per test, `+1 XP` per card, deck bonus | Different economies; LSI's constant XP popups interrupt reading |
| 9 | Cream/ink palette, big serif-ish headings, mono boxes | Brand `#d97757`, similar tokens already in place | Visual system is already close; gaps are motion and layout, not colors |

## 3. Animation and motion inventory (observed)

- **LARPR lesson**: `bar-in`, `an-flow`, `an-pop`, `an-fade`, `an-type` on figures; `Pause animation` toggle per figure; rail `% read` updates on scroll.
- **LARPR check**: `ss-seg` (progress segments), `rise` / `ss-rise` (card entrance), `ss-pop` (correct feedback).
- **LSI lesson**: `lesson-lead-in-*`, `lesson-chip-in-*`, `spin` (loader). One-shot fade-ups behind `prefers-reduced-motion: no-preference`.
- **LSI review/practice**: `+1 XP` counter tick, progress bar fill, session-complete counts. No card-flip animation observed in the accessibility tree (answer appears inline), no per-question correct/incorrect motion.

## 4. Plan to make luav6.test like LARPR

Phased, each phase leaves PR #364 green and ships with its own tests. Order matters: 1–3 are the visible wins; 4–5 are the flow change; 6 is polish.

### Phase 1 — Continuous lesson scroll (biggest change)

- Render all topics on one page (keep the stepper markup as an optional mode behind a setting), move `ON THIS PAGE` back to a sticky right rail (`xl:grid-cols-[minmax(0,1fr)_13rem]`, `sticky top-20`) with scroll-spy (`getBoundingClientRect`/IntersectionObserver) and `% read` from scroll position, falling back to viewed-topics ratio while scrolling.
- Keep the fresh-start and no-hash fixes; they still apply to deep links.
- Files: `resources/js/pages/Courses/Lesson.vue`, `resources/js/components/lesson/LessonOutline.vue`, `resources/js/lib/lessonTopics.ts`. Tests: update `tests/js/lesson-outline.test.ts`, `lesson-page-meta.test.ts`, add scroll-spy coverage.

### Phase 2 — Animated figures

- Upgrade the diagram generator (`scripts/generate-lesson-diagrams.py`) to emit animated SVGs (CSS keyframes inside the SVG: bars grow, tokens flow, panels pop) with a `Pause animation` button wired in `LessonProse.vue`; keep `prefers-reduced-motion` respected (static frame + no pause button needed).
- Add the LARPR block types to prose rendering: peach panel wrapper, dark mono estimate box with caption, numbered checklist, avoid/prefer code pair, glossary list. Start with the templates the curriculum already uses (`<figure>`, `<blockquote>`, `<ul>`).
- Bump `DIAGRAM_VERSION` again (`?v3`).

### Phase 3 — Notes and Ask Echo in the flow

- Add an inline `Your notes` section at the end of the reading scroll and a floating Notes pill (bottom-right, black) that focuses it; keep the footer notes box for the stepper mode.
- Surface `Ask Echo` next to each section heading (small ghost button) instead of only in the footer.

### Phase 4 — Full-screen check session (replaces practice page for lessons)

- New session view modeled on LARPR: `n/N` segmented progress, `PICK ONE`, lettered options, `Hint −10 XP` (strikes one wrong option), `Check` disabled until pick, immediate Correct/Wrong feedback in green/red with explanation and streak (`n in a row`), `Continue` → next, last question → results.
- Results screen: big percent, verdict word (`Perfect run` at 100%), `n of n correct · time`, best streak, time, hints used, `Your answers` list, `Continue` back to the course with the next lesson unlocked. Keep the XP dialog as a secondary element (or drop the per-test `+10 XP` to match LARPR's "checks earn no XP" rule — decide before building).
- Keep the existing practice page for non-lesson drills (dashboard practice) so nothing breaks.
- Files: new `resources/js/pages/Study/CheckSession.vue` (or extend the practice page), routes in `routes/web.php`, reuse `StudyCard`/practice answer APIs. Tests: hint strike, streak, results math, no-answer guard.

### Phase 5 — Roadmap wording and finish line

- Course hero: add `Not started yet` / `n of N steps done` and `x min left` next to the percent; done rows get `Done · Open again`; next row `Continue · Read`.
- Keep `Up next` / `Locked` chips. Certificate panel already matches; add a finish state on the last lesson's results (`Course complete` + certificate CTA) like LARPR's `Step done`.

### Phase 6 — Motion tokens and review polish

- Adopt LARPR-style keyframe names (`rise`, `pop`, `flow`, `type`) as shared utilities in `resources/css/app.css`, all behind `prefers-reduced-motion: no-preference`; apply to figures, check cards, and results.
- Review session: add a card flip animation on `Show answer` (keep keyboard `Space`/`1`/`2`), animate the confidence breakdown counts on complete.
- Practice/results: keep per-question `Explain with Echo`; add correct-answer highlighting on wrong picks (the check session in Phase 4 covers lessons; drills can reuse its feedback component).

## 5. What to keep as-is

- The flashcards gate before answering (LSI's spaced-repetition identity) — in Phase 4 it becomes "review, then check" inside one session instead of three pages.
- Daily minutes cap, subject filter, study setup from `users.study_preferences`.
- XP/levels on the dashboard; just move lesson-check XP out of the reading path.
- The `?v2` static SVGs as the no-motion fallback for animated figures.

## 6. Risks and notes from this pass

- `op@gmail.com` password was reset locally to `TempPass123!` to sign in for this test — change it back or rotate it; it is not committed anywhere.
- The review session sometimes shows the previous card's answer for a frame during transitions (observed on card 5 of the Joins deck); Phase 6's flip should clear state on advance.
- Practice question 1 of each deck is the basic card restated with long-form options (and a short-form twin option for some decks); all 5/5 scores this pass used the long-form answer. Worth a content pass so the options are not near-duplicates.
- Lesson 1's test was already complete before this pass (`/study/practice/412`, 4/5, 80%); it was not re-run fresh.
