# LSI UI/UX Audit

Summary of findings from source-code and live browser audits across `https://luav6.test` (Student Portal, Public/Auth, and Filament Admin Panel).

## 1. Completed Improvements (This Pass)

| Area | Issue | Resolution |
|---|---|---|
| **Design Tokens** | `resources/css/app.css` lacked centralized semantic status/elevation/motion tokens. | Added `--color-surface-elevated`, `--color-success`, `--color-warning`, `--color-info`, `--shadow-subtle/card/modal`, `--duration-fast/base`, and `--ease-apple` for both Light and Dark modes. |
| **CSS Build Hygiene** | `vite build` emitted 11 LightningCSS warnings on double-escaped selectors in exam & dyslexia styles. | Fixed all 14 lines (`\\/` → `\/`, `\\.` → `\.`); `npm run build` now completes with **0 CSS warnings**. |
| **Light-Mode Contrast** | `--color-muted-foreground` (`#7a756e`, `4.03:1`) and `--color-brand-strong` (`#c05a38`, `4.13:1`) fell short of WCAG 2.2 AA `4.5:1` on cream surfaces. | Updated to `#635e57` (`5.66:1` on bg / `6.01:1` on card) and `#a94626` (`5.47:1` on card / `5.85:1` with white text). |
| **Keyboard Focus** | Only two scoped `:focus-visible` rules existed in `app.css`. | Added a global `@layer base` `:focus-visible` outline using `var(--color-brand)`. |
| **Filament Visual Unity** | Admin panel used `"LuaV6 Admin"`, cold `Zinc`/`Amber`/`#070708` surfaces, heavy `70px` shadows, blue glows, and sidebar hover jitter (`translateX(2px)`). | Renamed to `LSI Admin`, aligned `primary` to `#d97757` and `gray` to `Color::Stone`, matched `#f5f0e8` / `#faf7f2` / `#1a1410` / `#221c18` surfaces, removed duplicate `@media (max-width: 79.98rem)` block, replaced hover jitter with subtle tint, and added `@media (prefers-reduced-motion: reduce)`. |
| **Admin Mobile Topbar** | On `390×844`, `Bot Operations` and `Echo AI` pills wrapped onto two lines, squishing Search and clipping the `AU` user menu off the right edge. | Collapsed trigger labels to `hidden sm:inline` icon-only pills (`h-9 w-9 sm:w-auto sm:px-3`) with `whitespace-nowrap`. |
| **Admin Table Pagination** | Per-page `<select>` rendered double dropdown arrows (native `▼` + Filament chevron). | Added `appearance: none; -webkit-appearance: none; background-image: none;` to `.fi-pagination-records-per-page-select select, .fi-select-input`. |
| **Welcome Mobile Touch Targets** | Header `Toggle Theme` (`32×32`) and `Open Menu` (`36×36`) fell below `44px`. | Updated both buttons to `min-h-11 min-w-11` (`44×44px`). |
| **Onboarding Overlay Transition** | Non-reactive `creatorChatPending` left a dark blank canvas stuck after completing `CreatorWelcomeChat` on `/dashboard`. | Added reactive `creatorChatFinishedInSession` flag and cleared `claimPromptReady` / `isClaimModalOpen` on section join transition. |

## 2. Visual Verification Results

- **Student `/dashboard` Light & Dark** (`1440×900`, `768×1024`, `390×844`): High-contrast warm cream/espresso surfaces, cohesive cards, tabular XP/ranking data.
- **Admin `/admin` Light & Dark** (`1440×900`, `768×1024`, `390×844`): Displays `LSI Admin`, matches Student Portal palette and restraint, zero cold-black/blue drift.
- **Study, Course Syllabus & Certificates**: Clear path hierarchy, Course Paywall Modal (`Pay ₱499` / `Join Section (Free)`) renders cleanly, and certificate preview/verification pages use consistent spacing and typography.

## 3. Known Backlog Items (Non-Blocking)

1. **Local Course Cover S3/MinIO Service**: On `/admin/courses`, 5 cover previews request `http://localhost:9000/storage/course-covers/*.jpg` which return `ERR_CONNECTION_REFUSED` when local MinIO isn't running.
2. **Welcome Section `04` (`100vw`)**: Uses `100vw` which extends slightly past `clientWidth` by the scrollbar width (`7.5px`/`15px`) without causing body scroll; consider `w-full` or `overflow-x: clip` when revisiting `Welcome.vue`.
3. **Dashboard Mobile Floating Chat FAB**: On `390×844`, the floating chat button overlaps the `20%` text inside the Level 2 card at initial scroll depth; consider adding bottom padding or shifting FAB clearance.
4. **Filament Small Topbar Controls**: Native Filament `Expand sidebar`, `Notifications`, and `User menu` buttons render at `24–36px` on mobile without overriding Filament internals.
5. **Exam Mode Hardening**: Continue consolidating legacy exam skew/bracket utility overrides into token-driven styles over time without altering persistence or grading behavior.
