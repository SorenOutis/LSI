# LARPR Onboarding — Flow, Style and Motion Summary

Captured from the live app at `https://larpr.app/app/welcome` (signed in with Google), 2026-12-11.
Values below are read from the rendered page (computed styles and stylesheet rules), not from source code.

## 1. Flow

| # | Screen | Progress bar | What the user does |
| --- | --- | --- | --- |
| 1 | Welcome | 20% (16.7% with a topic) | Reads the pitch, enters a display name, clicks **Continue**. |
| 2 | "What do you want to get better at?" | 40% (33.3%) | Picks one or more topics (multi-select). **Continue** stays disabled until one is chosen. |
| 3 | "Which language do you code in?" | 50% | Picks one language (single-select, JavaScript preselected). **Continue** is enabled at once. |
| 4 | "Where are you today?" | 66.7% | Picks one experience level (**Still learning** preselected), then sets a **Daily goal** from 5 to 20 min (10 min preselected, shown as "Regular"). |
| 5 | "What you'll keep sharp" (only with a topic) | 83.3% | Reads a card for each chosen topic: the track name, the roadmap line, and 3 example challenges. No input. |
| 6 | "Make it a promise" | 100% | Reads a pledge letter with their name and today's date, then **presses and holds** the dark button for 1.6s to pledge. |
| 7 | "Bryl · Developer" chat intro | none (no card) | Reads six short chat bubbles that welcome them by first name. Then taps anywhere to start the app. |
| 8 | App home (`/app`) | none | Lands on "Good morning, Ortiz!". A short tour prompt asks "would you like a quick tour?" first. Then the home page shows the daily challenge, the roadmap, skill dailies and progress. |

- The progress fill is `position / (M + 1)`, where the welcome screen is position 1 and `M` is the step total in the counter. Example: the track step shows 5/6 = 83.3% (measured).

- The counter shows **"Step N of M"**. The welcome screen shows no number. The counter starts at the topic step.
- **The step total depends on the topic choice.** With no topic it reads **"1 of 4"**. After one topic is picked it reads **"1 of 5"**, because the topic step adds the "What you'll keep sharp" screen. So `M = 4`, or `5` when at least one topic is picked.
- The progress fill follows that total, so the bar jumps back a little when a topic is picked.
- A page reload starts the flow again at the welcome screen. Answers are not kept between loads.

- One step per screen, no scroll on the welcome step; the body scrolls when content is long. The language list (10 rows) needs a scroll inside the card body.
- Navigation is **Continue** (primary, right) and **Back** (left, step 2 onward).
- The progress bar is a 6px segmented track that fills left to right. It advances on every step. It is capped at 160px in the top bar.
- Step 4 puts two questions on one card: experience level (list of 4 rows) and daily goal (a slider block).
- Step 5 lists one folding track card per chosen topic. The card is open by default.
- The last screen is a pledge: no input field, just one hold-to-confirm button at the bottom.
- After a full 1.6s hold the button label changes to **Pledged. Let's go!**. The screen then moves on by itself; no second click is needed. The URL stays `/app/welcome`.
- Step 7 has no card, no step counter and no progress bar. It is a full-screen chat, like a message thread from the founder.
- `Tap anywhere to start` loads the app home at `/app`. Opening `/app/welcome` again shows the onboarding from step 1, with the name kept but no topic selected.
- The name typed in the welcome step is pre-filled and pre-selected, so the user can press Enter or click Continue.
- The welcome heading has an inline dictionary tooltip: the word **larp** is a highlighted chip; hover or keyboard focus opens a definition card.

## 2. Layout

- Full-screen cream backdrop (`.ob-screen`): `min-height: 100dvh`, grid centered, 24px padding.
- Card (`.ob-card`): `width: min(640px, 100%)`, `height: min(680px, 100dvh - 48px)`.
- Left-aligned content column, fixed 36px side padding: top bar (28px) → scrolling body (32px/36px/8px) → footer (100px).
- Body content width is 568px. Welcome step content is vertically centered; other steps start at the top.
- Step 7 breaks the card pattern: `.fc-screen` fills the view, centers one column of `min(460px, 100%)`, cream background, 32px/20px padding. The whole screen is the click target (`cursor: pointer`).

## 3. Style

### Colour tokens (`:root`)

| Token | Value | Use |
| --- | --- | --- |
| `--ink` | `#0a0a0a` | Text, dark buttons |
| `--ink2` | `#404040` | Secondary text |
| `--muted` | `#737373` | Captions, eyebrows |
| `--tertiary` | `#a3a3a3` | Disabled text, tick labels |
| `--stone` | `#e3e1de` | Hover fill, disabled button |
| `--surface` / `--cream` | `#f2f1ee` | Page background, inputs, option chips |
| `--card` | `#fff` | Card, tooltip |
| `--orange` | `#e96e3a` | Primary action, selected, progress fill |
| `--orange-dark` | `#d35722` | Accent text on pale orange |
| `--orange-pale` | `#ffd6c5` | Highlight chip, selected chip fill |
| `--green` | `#3aa65e` | Correct/success |
| `--red` | `#ed6f68` | Error/destructive |

Topic icons use `tone-*` classes that set `--tone` / `--tone-pale` (orange, blue, green, purple, yellow, red).

### Type

- Display and UI: `Inter Variable`, with system stack fallback.
- Meta and labels: `ui-monospace` (SF Mono / JetBrains Mono) — small, uppercase, wide tracking.
- Heading scale: h1 `clamp(30–48px)` / weight 600 / tracking -0.045em / line-height 1.08. h2 `clamp(24–30px)` / 600 / -0.04em.
- Body: 15px, weight 500, tracking -0.48px. Inputs and buttons: 17px. Captions: 14px.
- Eyebrow: 11px, uppercase, `0.06em` tracking, muted colour.

### Shape

- Card: 16px radius, except the top-right corner: `clamp(72px, 11vw, 160px)`. This is the signature shape of the screen.
- Card has no border, no shadow. It sits on the cream page by contrast alone.
- Buttons and inputs: 12px radius. Option chips: 18px. Tooltip: 16px. Checkbox: 6px.
- Progress track: square ends, 6px tall, divided into 20 segments by a CSS mask (5% per segment, 2px gap). Track is ink at 8% opacity. The fill is a left-to-right gradient from orange at 55% lightness to full orange.
- **Daily goal block** (`.ob-goal`): cream panel, 144px tall, 14px radius, `14px 20px 12px` padding. It holds a label row, the value, a range slider and four tick buttons.
- **Range slider** (`.ob-range`): 10px tall pill, orange fill up to the value, stone grey after it. The thumb is a 28px white circle with a 7px orange border and an orange glow shadow.
- **Tick buttons** (`.ob-ticks`): 12px mono labels `5m`, `10m`, `15m`, `20m`, evenly spread. The active one is ink, the rest are tertiary grey.

### Components

- **Primary button** (`.key.orange`): orange fill, white text, 52px min-height, 24px side padding, 17px/500, label "Continue".
- **Option chip** (`.option.ob-topic`): 56px tall, 16/18px padding, 18px radius, cream fill; checkbox on the left, label, coloured topic icon on the right.
- **Level row** (`.option.ob-level`): about 71px tall, `10px 18px` padding, 14px radius, 16px gap, flex row: round tick, language logo (22px), then two lines. Line 1 is the language name, 15px/500, ink. Line 2 is a short use case, 13px/400, muted. The selected row has a pale orange fill and a 2px inset orange ring. The check mark is a 12px tick in a small circle.
- **Hint line** under the language list: 13px muted, e.g. "Writing and running code works in JavaScript, TypeScript and Python."
- **Goal value** (`.ob-goal-val`): `10 min` in 22px/700 ink, then the word `Regular` in 15px/500 muted. It pairs a number with a plain-language label, and the line under the slider says `70 minutes of practice a week. Change it any time.`
- **Track card** (`.ob-track`): cream fill, 14px radius, single column, 8px gap. The open card takes a pale tint of the track colour (`--tone-pale`).
- **Track head** (`.ob-track-head`): 65px tall, `12px 16px` padding, 14px gap: a coloured track icon, the track name in 600, a second line in 13px muted (for example `AI Engineer: RAG to agents · 8 roadmap steps`), then a chevron that turns 180° when open.
- **Track body**: a list of 3 challenges in 14px, 54px left padding, each with a small check icon in the track colour.
- **Pledge block** (`.ob-pledge`): no card of its own. It sits directly on the white card with a 40px left padding. A big orange quote mark `“` (Georgia, 120px, 16% opacity) sits top left, and a 3px orange vertical rule runs down the left side. Body text is 20px `--ink2` with 1.5 line height. The daily minutes are wrapped in `b` with a 22% orange marker highlight on the lower part of the line. The sign-off row is split left and right by a dashed top border: `— Ortiz Bugtong Jr` in 16px/650 on the left, the date in 12px mono muted on the right.
- **Hold button** (`.ob-hold`): full-width, 52px, 12px radius, black fill, white text 16px/600, hand icon at 20px tilted -40°. It carries `--hold: 1600ms` as a CSS variable. There is no separate "Continue".
- **Input**: 55px tall, cream fill, 12px radius, 15/16px padding.
- **Tooltip**: 340px wide white card with the word, pronunciation (`/ˈlɑːr.pɪŋ/ · verb`), two numbered meanings, one example sentence.
- **Segment grid** (`.grid`): topics are in a responsive grid, `repeat(auto-fill, minmax(200px, 1fr))`, 10px gap — two columns on the card.

### After the pledge: the chat intro (step 7)

- **Screen** (`.fc-screen`): cream `#f2f1ee`, full height, one centered column. A confetti `<canvas class="fc-confetti">` is mounted over the screen but drew nothing in this run.
- **Column** (`.fc-chat`): 460px wide, 6px gap between rows.
- **Name row** (`.fc-name`): `Bryl · Developer` in 13px, indented 52px to line up with the bubbles. "Bryl" is `--muted`, "· Developer" is `--tertiary`.
- **Bubble** (`.fc-bubble`): light grey `#e9e9eb`, 18px radius, `9px 16px` padding, 17px text (`16px` under 640px), line height 1.45, tracking -0.02em. Bubbles hug their text, so each one is its own width.
- **Avatar** (`.fc-av`): 36px round image, `/img/bryl.jpg`. It sits on the left of every row but is only visible in the last bubble, where the `tail` class adds the small grey tail shape.
- **Row** (`.fc-row`): bottom-aligned flex, 8px gap, 24px right padding so bubbles never touch the right edge.
- **Inline pills** (`.fc-pill`): key words in a bubble sit in a rounded chip. Examples seen: `work` (blue), `debugging` (red), `decisions` (purple), `10 minutes` (orange), `AI help` (purple), `sharp` (green). The chip uses the `tone-*` colour as text on the pale tint, 16px/500 (`15px` under 640px), `1px 10px` padding, full radius, with a small line icon.
- **Agent icons** (`.fc-agents`): four 20px white rounded squares, each with a tiny model logo, overlap by -6px and tilt -10°/6°/-5°/9°.
- **Typing dots** (`.fc-typing`): three 8px grey dots, shown before a bubble's text starts.
- **Tap hint** (`.fc-tap`): `Tap anywhere to start` at the right edge, 15px muted, with a 28px hand icon tilted -40°.
- **Style note**: this screen keeps the cream page and Inter type but drops the card, the orange action and the mono labels. The mood moves from a form to a friendly one-to-one message.

## 4. Motion (excluding cursor/pointer effects)

| Element | Animation / transition |
| --- | --- |
| Card on load | `ob-in` 0.6s `cubic-bezier(.2,.7,.2,1)`: opacity 0→1, blur 12px→0, translateY 10px→0, scale .985→1 |
| Step content on each step | `ob-in` 0.45s, same easing |
| Step leaving | `ob-leave` 0.24s ease-in: blur 0→12px, translateY 0→-8px, scale → .985 |
| Progress fill | `width` 0.4s `cubic-bezier(.23,1,.32,1)` |
| Primary button | `transform` .12s, `opacity` .15s; `:active` → `translateY(1px) scale(.98)`; disabled → stone grey, `not-allowed` |
| Option chip | background and border-color .1s; hover → stone fill; selected → pale orange fill + 2px inset orange ring |
| Checkbox tick | `stroke-dashoffset` 24→0, .25s with .05s delay — the tick draws in |
| Topic icon | static stroke; selected row scales the icon 1.08 (`ob-level.selected`) |
| "larp" hand icon | `ls-wiggle` 2.6s ease-in-out infinite: small rotate left/right |
| "larp" chip/tooltip | background .2s; tooltip opacity, transform, visibility .18s |
| Input focus | instant 2px inset ink ring |
| Range slider thumb | `transform` .15s; hover → scale(1.08), drag → scale(1.18); focus → 4px orange ring |
| Range slider fill | `background` .2s as the value moves |
| Tick buttons | `color` .15s when the active tick changes |
| Track card folding | `grid-template-rows` 0fr→1fr, .3s `cubic-bezier(.2,.7,.2,1)`; card background .15s |
| Track chevron | rotates 180° on open (same .15s background transition group) |
| Hold-to-pledge fill | orange layer `scaleX(0→1)` from the left, **linear over 1.6s** while held; on release it returns in .35s ease-out |
| Hold button press | `transform` .15s → scale(.98) while held |
| Hold hand icon | stops wiggling while held, then scales to .9 |
| Chat bubble arriving | `fc-in` 0.32s `cubic-bezier(.2,.9,.3,1.2)`: `translateY(8px) scale(.92)` → none, from the bottom-left corner |
| Typing dots | `fc-dot` 1.2s ease-in-out infinite, 0.15s stagger: opacity .35→1 and `translateY(-3px)` |
| Tap hint | `fc-tap-in` 1.2s ease with 1s delay: opacity 0→1, blur 10px→0, `translateY(6px)`→0 |
| Tap hint hand | `ob-wiggle` 2.6s ease-in-out infinite (same wiggle as the "larp" icon) |
| Leaving step 7 | `.fc-screen.fc-leave` sets the page white (.5s) and plays `fc-out` .45s on the chat: opacity → 0, blur 14px, `scale(.98)` |
| Reduced motion | All step-7 animations are switched off under `prefers-reduced-motion: reduce` |


Keyframes used here: `ob-in`, `ob-leave`, `ob-pop`, `ls-wiggle`, `ob-wiggle`. The stylesheet also defines shared motion (`rise`, `spin`, `shimmer`, `flip-in`, `tour-*`) for other screens.

Excluded on purpose: the full-screen `canvas.sakuga-fx` decorative layer (pointer/cursor effects).

## 5. Interaction rules seen

- Continue is disabled on step 2 until at least one topic is selected.
- Step 3 is single-select: one language, preset to **JavaScript**. Picking another row moves the selection. A hint under the list tells which languages support writing code.
- Step 4 uses the same rows for experience level, preset to **Still learning**. The daily goal starts at 10 min. Each goal value has a name, and the weekly total updates as the slider moves.
- Step 5 is read-only: the only buttons are **Back** and **Continue**. The copy sells the result ("Pass a track's hint-free final test (80%+) for a certificate anyone can verify.") rather than asking for another input.
- The last step changes the action: the primary button becomes **Press and hold to pledge**. A single click does nothing. The user must hold for 1.6s, so the commitment is deliberate. The pledge text repeats the chosen daily minutes (10) and uses the name from the welcome step.
- The date in the signature comes from the device clock (it showed December 12, 2026).
- Topics are buttons with `aria-pressed`, so selection is a toggle, not a radio.
- Step 7 needs no button: the whole screen is the target. The chat bubbles play in order, the last one is fully shown, then the tap hint fades in. It names the user by first name only ("Ortiz"), not the full name.
- The chat is a short founder letter: the problem (AI did the work, the skills got slower), the fix (10 real minutes a day, no AI), and the ask (`Tap anywhere to start`). It repeats the chosen daily minutes.
- Copy is short and reassuring: "Pick one or more. You can change this later."
- The tone is playful in the headline ("Stop the larp") and direct in the sub-line ("5 minutes of real practice a day, without AI doing the thinking.").
- Micro-detail: the "larp" chip teaches the word inside the heading, so no separate explainer screen is needed.

## 6. First app screen: Home (`/app`)

### Tour prompt (on first load)

- A full-screen overlay (`.tour`) with a white wash at 90% (`.tour-wash`) sits over the page. The page behind is heavily blurred.
- A mint green card in the middle holds the same chat language as step 7: the name row `Bryl · Developer`, a round photo, and two white bubbles: `welcome to larpr, Ortiz!` and `would you like a quick tour?`
- Two replies under the bubbles: **No thanks** (red text, no fill) and **Yes, show me** (blue pill, `#0a84ff`). Reply buttons are 44px tall with a full radius and `:active { transform: scale(.96) }`.
- **No thanks** closes the prompt and the page becomes sharp.

### Layout

- Desktop shell (`.shell`): a 248px white sidebar plus the main column. The sidebar is full height with `24px 16px` padding and 2px item gap.
- Main padding is `32px 16px 80px 40px`. At a 985px window the content column is 681px wide. There is no centered max-width wrapper.
- Sidebar order: LARPR wordmark → Hide sidebar → **Home** → World `BETA` → rule → Practice, Playground (locked) → Learn → rule → Community, Resources (locked) → orange **Get full access** pill → Announcements → Send Feedback → Theme toggle → profile card (`Ortiz Bugtong Jr`, `0 XP · 0-day streak`).
- Top bar (`.userbar`): bell button on the right, then a cream account pill: 28px photo, `Ortiz`, chevron.
- Page head (`.page-head`): the date `Saturday, December 12` in 15px muted, then `Good morning, Ortiz!` in 46px/450 with tight tracking.
- Content is a 28px stack of blocks: a two-card row (`.grid.home-top`, 12px gap), Skill dailies, a stats strip, a two-card pair, then community.

### Style

- Page background is white. The onboarding cream and orange carry over only as accents: cream cards, an orange "Get full access" pill, orange icons.
- **Cards** (`.card`): cream `#f2f1ee`, 22px radius, 18–20px padding. This is the base shape of the app.
- **Daily challenge card** (`.card.daily-card`): green `#3aa65e`, white text, 22px radius, 20px padding, two columns at desktop. It has a big pale lightning-bolt shape in the top left and a large `Daily challenge` title in 30px/700. Under it: `#340 · 5 QUESTIONS · DEVOPS` in 13px at 78% white, then an 18px line of copy, then four task chips (`Find the bug`, `Quiz`, `Build the system`, `Terminal`) plus `Write code` and `Up to 140 XP` in white 18% pills, 13px/600, full radius.
- **Daily button** (`.key.block`): full width, 55px, ink `#0a0a0a`, white 17px/500, 12px radius, label `Start daily challenge` with a long arrow that moves 4px right on hover.
- **Roadmap card** (`.card.tone-orange`): cream, 201px wide in this run, orange icon tile, `CONTINUE ROADMAP` eyebrow, `AI Engineer: RAG to agents` in bold, a grey progress bar, `Step 1 of 8 · earns the AI Engineering`, then a white inner card with `Tokens & context windows` and `Why your prompt got truncated. · 6 min`, then a black `Open roadmap` button.
- **Skill dailies** (`.skd-item`): seven small cream tiles, 118px wide, 18px radius, 14px padding, each with a coloured icon tile and `5 questions`.
- **Stats strip** (`.stat-strip`): one cream card, `18px 0` padding, split into TODAY `0 / 10 min`, STREAK `0 days`, THIS WEEK `0 XP`, REVIEWS DUE `0` in small mono labels with short captions.
- **Sidebar link**: 45px tall cream pill (`border-radius: 999px`, `11px 14px`) when active. The locked items are grey with a small lock icon.
- **Account pill** (`.userbar-me`): cream, full radius, 42px tall, `14.5px/600` name.

### Motion (app home)

| Element | Animation / transition |
| --- | --- |
| Sidebar hide | `.shell` `grid-template-columns` 0.3s `cubic-bezier(.3,.7,.4,1)` |
| Sidebar links | color .25s, background-color .25s, transform .2s |
| Cards | background .15s, transform .15s on hover |
| Skill dailies tiles | transform .15s, background .15s |
| Buttons (`.key`) | `transform` .12s; `:active` → `translateY(1px) scale(.98)` |
| Long arrow | `translate(4px)` on button hover |
| Account pill | background .2s, transform .15s |
| Tour overlay | `tour-in` .5s ease; `tour-out` .35s on close |
| Tour wash | `tour-wash-in` .9s, 0.1s delay |
| Tour spotlight hole | box-shadow mask 200vmax; position and size .75s `cubic-bezier(.65,0,.35,1)` |
| Tour bubble | blue `#0a84ff`, radius `4px 18px 18px`, max 300px, with a blinking caret `tour-blink` 1s steps(1) |
| Tour pointer | moves with `transform` .9s `cubic-bezier(.5,0,.2,1)`; floats `tour-float` 3.4s ease-in-out infinite |
| Tour replies | `fc-tap-in` .5s; `:active` → `scale(.96)` |
| Tour dots | active dot grows 6px→16px and turns blue (.3s) |

## 7. Learn (`/app/learn`)

### Layout and content

- Page head: `Learn` in 34px/800 with the app's display font (Unbounded), and two small buttons on the right: **My topics** (ink, active) and **All** (cream).
- **How it works strip** (`.learn-how`): three cream blocks in a row, shaped like arrows. The first has a 22px left radius, each block ends in an 18px point, and each overlaps the next by 10px.
- Each block: a 30px black circle with a white number, a 15px/650 title, and a 13px muted caption.
  1. `Read a short lesson` — `Around 7 minutes`
  2. `Answer a few questions` — `To check it actually stuck`
  3. `Pass the final test` — `Score 80% to earn the certificate`
- **Path card** (`.rm-card`): one card in this run, 333px wide. Cream body, 22px radius, whole card is the link.
- The card art sits on top at a 2:1 ratio, pale orange fill. It is a small hand-made drawing of a document with an orange arrow into a chat window titled `assistant`, with a `source: p.4` line.
- Card body, `18px 20px 20px` padding, 8px gap: eyebrow `AI ENG · INTERMEDIATE` in 11px muted, title `AI Engineer: RAG to agents` in 19px/650, a 15px summary line, `4 lessons · 2 quizzes · 1 project · 1 final test` in 14px/550, `About 7 weeks · 29.4K learners` in muted, then the footer action `Start path →` in orange 15px/650.
- **Cheat sheets**: section title with the caption `Quick reference pages`, then eight rows in two columns. Each row is 44px tall with a 1px bottom line: a 15px/600 title and a 13px muted subtitle. Rows: Big-O at a glance, Git rescue, HTTP & APIs, Latency numbers, LLM engineering, OWASP 2025, kubectl survival, Everyday digital toolkit.
- The page is not locked. It opens on the free preview, and the sidebar shows no lock on Learn.

### Motion (Learn)

| Element | Animation / transition |
| --- | --- |
| Path card | `transform` .2s `cubic-bezier(.23,1,.32,1)`, `box-shadow` .2s; hover → `translateY(-3px)` with a soft 30px shadow |
| Path card art | drawing `scale(1.04)` .4s on card hover |
| Path card arrow | `translate(3px)` .2s on card hover |
| Cheat sheet row | title turns orange and underlines over .15s on hover |
| Small buttons | `transform` .12s; `:active` → `translateY(1px) scale(.98)` |

## 8. Roadmap detail: AI Engineer: RAG to agents (`/app/learn/3`)

Values in this section come from the screen and its text, not from computed styles (the style probe was not available for this page).

### Layout and content

- Top left: a quiet `‹ All roadmaps` link. Then a wide hero panel with large rounded corners, split into two halves.
- **Left half** is pale peach. It holds: eyebrow `AI ENGINEERING · INTERMEDIATE` in small spaced mono caps, the title `AI Engineer: RAG to agents` in the chunky Unbounded face (about 60px, 3 lines), and the summary line `See how apps like ChatGPT are built: feeding them your own documents, checking answers, and letting them act.`
- Under the summary are three white pill chips with orange line icons: `1 hr 38 min of learning`, `About 7 weeks at a few minutes a day`, `29.4K learners`.
- Then `Not started yet` in bold, a segmented progress bar in pale white blocks, a large orange button `Start the first step →`, and the muted line `Next: Tokens & context windows`.
- **Right half** is a slightly deeper peach and repeats the small illustration from the Learn card: a document, a dashed orange arrow, and an `assistant` chat window with a `source: p.4` label.
- **Your path** below: the caption `Do the steps in order. Each one unlocks the next.` and eight step cards:

| Step | Type | Time | Title | Line |
| --- | --- | --- | --- | --- |
| 1 | Lesson | 6 min | Tokens & context windows | Why your prompt got truncated. `6 sections · 6 questions`, action `Start · Read` |
| 2 | Lesson | 8 min | Embeddings | Similarity search from first principles. |
| 3 | Project | 30 min | Build a RAG pipeline | Chunk, embed, retrieve, generate. |
| 4 | Practice | 12 min | Evals that matter | Measure before you tweak prompts. |
| 5 | Practice | 10 min | LLM structured outputs | Reliable JSON from unreliable models. |
| 6 | Lesson | 10 min | Tool calling & agents | Loops, tools and guardrails. |
| 7 | Lesson | 8 min | Shipping LLM features | Latency, cost, fallbacks and tracing. |
| 8 | Final test | 14 min | Prompt-injection gauntlet | Break and defend five agents. |

- Each card carries a small type label (`LESSON`, `PROJECT`, `PRACTICE`, `FINAL TEST`), `STEP n`, and the minutes. Step 1 is open and its row is a button. Steps 2 to 8 are disabled and show `Finish step N to unlock`. This lock is progress, not a paywall: the page opens on the free preview.
- **Right rail** (three small blocks):
  - `What you'll be able to do`: build a RAG pipeline with structured outputs; write evals that catch regressions before users do; defend an AI feature against prompt injection.
  - `CERTIFICATE` → `AI Engineering`, with `Pass the final test with 80% or more, without hints. You get a link anyone can use to check it.`
  - `How each step works`: Lessons explain one idea with pictures and examples. Quizzes check that it stuck. Projects have you build something real. The final test mixes everything and earns the certificate.
- Colour and shape continue the app style: pale peach hero, cream cards, orange action, 22px card radius, and the Unbounded display face only for the big title.

## 9. Not verified

- The styles of the roadmap page were not measured this run: only the screen and its text were read.
- Opening step 1 (the lesson reader), the quizzes, and the certificate page.
- The **All** filter on Learn.
- The cheat sheet pages themselves.
- The tour steps after **Yes, show me**.
- The locked pages (Practice, Playground, Community, Resources).
- What the hold button does when released too early.
- The folded (closed) look of a track card: the single card was open in this run.
- The saved result: whether these answers show up in Settings after the pledge.
- Hover/focus visuals with a real pointer (states above come from stylesheet rules).
- Mobile layout, and reduced-motion behaviour.
