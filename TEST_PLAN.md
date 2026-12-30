# End-to-End Test Plan

**Branch:** `test/e2e-full-audit`
**Environment:** Local (`https://luav6.test`, `APP_ENV=local`, SQLite)
**Payments:** Polar Sandbox (`https://sandbox-api.polar.sh`)
**Legend:** `[x] PASS` Verified passing · `[x] FIXED` Bug found, fixed, retested & committed · `[!] BLOCKED` Cannot complete (reason noted) · `[N/A]` Not applicable in codebase

---

## Roles & Access Matrix

| Role | Account | Expected Access |
| --- | --- | --- |
| Guest | (unauthenticated) | Public pages, auth pages, certificate verify; redirected from `/dashboard`, `/admin`, `/settings/*` |
| Verified Student (Free) | `e2e-student@gmail.com` (started as `@example.test`) | Student portal, Module 1 / free study; blocked from `/admin` (403), `/admin/exams/*` (403), Modules 2+ (paywall) |
| Verified Student (Paid / LSI Pro) | `e2e-student@gmail.com` (after Polar Sandbox checkout) / `e2e-voucher@example.test` (after voucher) | Full student portal + Modules 2+ unlocked; still blocked from `/admin` (403) |
| Banned Student | `e2e-banned@example.test` | Blocked on `/dashboard` with `Access restricted` / `Account suspended` modal and `Log out` button |
| Workspace Admin / Educator | `e2e.educator.luav6@gmail.com` | `/admin` scoped to own workspace; blocked/hidden from super-admin-only pages & resources |
| Super Admin | `e2e-superadmin@example.test` | Full access to `/admin`, all resources, system settings, payments/refunds, jobs monitor |

---

## Part A — Admin Side (`/admin` Filament 5 Panel & Custom Admin Routes)

### A1. Admin Auth & Permissions
- [x] PASS — Unauthenticated visit to `/admin` redirects to `/admin/login` (`https://luav6.test/admin/login`)
- [x] PASS — `/admin/login` rejects invalid credentials with validation error (`"These credentials do not match our records."`)
- [x] PASS — Normal student attempting `/admin` gets 403
- [x] PASS — Normal student attempting `/admin/exams/submissions` gets 403
- [x] PASS — Normal student attempting `/admin/graphify/view` gets 403
- [x] PASS — Normal student attempting `POST /admin/workspace-seats/checkout` gets 403 (covered by `WorkspaceSeatStripeCheckoutTest`; GET returned 405 in browser)
- [x] PASS — Educator (`e2e.educator.luav6@gmail.com`) can log in to `/admin` and see scoped dashboard (`E2E Educator's Workspace`)
- [x] PASS — Educator blocked/hidden from `/admin/admins` (403)
- [x] PASS — Educator blocked/hidden from `/admin/workspaces` (403)
- [x] PASS — Educator blocked/hidden from `/admin/pricing-settings` (403)
- [x] PASS — Educator blocked/hidden from `/admin/maintenance-settings` (403)
- [x] PASS — Educator blocked/hidden from `/admin/backup-restore` (403)
- [x] PASS — Educator blocked/hidden from `/admin/adsense` (403)
- [x] PASS — Educator blocked/hidden from `/admin/educator-requests` (403)
- [x] PASS — Educator blocked/hidden from `/admin/platform-graph` (403)
- [x] PASS — Super Admin (`e2e-superadmin@example.test`) can log in to `/admin`

### A2. Admin Dashboard & Global Chrome
- [x] PASS — `/admin` dashboard loads without 500s or JS console errors
- [x] PASS — All dashboard widgets render on scroll (lazy widgets included)
- [x] PASS — Command Center, Analytics Overview, Neuron Usage, Season Progress, Activity Trend, Exam Performance, Activity Feed, Latest Submissions, Top Students, Section Comparison, Student Risk, Quick Actions, Recent Support Tickets
- [x] PASS — Workspace switcher / header triggers (Plan trigger visible for Educator; Bot Operations & AI Copilot triggers work for Super Admin; note: Copilot iframe logged 404 calls for a stale chat UUID before falling back cleanly)
- [x] PASS — Sidebar navigation groups rendered cleanly (System collapsed by default; Educator hides super-admin-only links)

### A3. Academics Resources
- [x] PASS — `/admin/courses` (200, `Courses - LSI Admin`)
- [!] BLOCKED — `/admin/course-modules/{record}/edit` (no courses seeded in local SQLite DB)
- [!] BLOCKED — `/admin/lessons/{record}/edit` (no courses seeded in local SQLite DB)
- [x] PASS — `/admin/study-decks` (200, `Study Decks - LSI Admin`)
- [x] PASS — `/admin/study-deck-categories` (200, `Study Categories - LSI Admin`)
- [x] PASS — `/admin/learning-materials` (200, `Learning Materials - LSI Admin`)
- [x] PASS — `/admin/learning-material-categories` (200, `Learning Material Categories - LSI Admin`)
- [x] PASS — `/admin/sections` (200; CRUD & validation PASS: empty submit blocked, missing season blocked, created/edited/searched/deleted test section + temp season)
- [x] PASS — `/admin/seasons` (200, `Seasons - LSI Admin`)

### A4. Assessments & Grading
- [x] PASS — `/admin/exams` (200, `Exams - LSI Admin`)
- [x] PASS — `/admin/exam-submissions` (200, `Exam Submissions - LSI Admin`)
- [x] PASS — `/admin/assignments` (200, `Assignments - LSI Admin`)
- [x] PASS — `/admin/activity-tasks` (200, `Activity Tasks - LSI Admin`)
- [x] PASS — `/admin/grades` (200, `Grades - LSI Admin`)
- [x] PASS — `/admin/grading-sheet-workspace` (redirects to `/admin/grades`, 200)
- [x] PASS — `/admin/student-course-progress` (200, `Student Course Progress - LSI Admin`)
- [x] PASS — `/admin/course-certificates` (200, `Issued Certificates - LSI Admin`)
- [x] PASS — `/admin/exams/submissions` (200, `Exam Submissions - LSI`)
- [!] BLOCKED — `/admin/exams/{exam}/submissions` (no exams seeded in local SQLite DB)
- [!] BLOCKED — `/admin/exams/{exam}/answer-report` (no exams seeded in local SQLite DB)

### A5. AI Studio
- [x] PASS — `/admin/ai-chat` (200, `Echo AI - LSI Admin`)
- [x] PASS — `/admin/ai-assistant-app` (200, `Echo AI - LSI Admin`)
- [x] PASS — `/admin/ai-settings` (200, `Platform Settings - LSI Admin`)
- [x] PASS — `/admin/ai-usage-dashboard` (200, `AI Usage & Budgets - LSI Admin`)
- [x] PASS — `/admin/ai-daily-reports` (200, `AI Daily Reports - LSI Admin`)
- [x] PASS — `/admin/ai-question-drafts` (200, `AI Question Drafts - LSI Admin`)
- [x] PASS — `/admin/ai-essay-feedback-drafts` (200, `AI Essay Feedback Drafts - LSI Admin`)
- [x] PASS — `/admin/echo-unmatched-prompts` (200, `Echo Missed Prompts - LSI Admin`)
- [x] PASS — `/admin/platform-ai-bots` (200 + `/operations` 200)
- [x] PASS — `/admin/platform-graph` (200, `Platform Architecture Graph - LSI Admin`)
- [!] BLOCKED — `/admin/graphify/view` (404 `Architecture Graph Not Generated Yet` — requires running `php artisan graphify:generate .`)

### A6. Community
- [x] PASS — `/admin/announcements` (200; CRUD & validation PASS: empty submit blocked, created/edited/verified/deleted test announcement)
- [x] PASS — `/admin/community-posts` (200, `Lounge Posts - LSI Admin`)
- [x] PASS — `/admin/community-stories` (200, `Stories - LSI Admin`)
- [x] PASS — `/admin/community-featured` (200, `Featured Highlights - LSI Admin`)
- [x] PASS — `/admin/community-invites` (200, `Lounge Invites - LSI Admin`)
- [x] PASS — `/admin/ngl-messages` (200, `Anonymous Messages - LSI Admin`)
- [x] PASS — `/admin/community-settings` (200, `Community Lounge Settings - LSI Admin`)
- [x] PASS — `/admin/profile-music-tracks` (200, `Profile Music Tracks - LSI Admin`)

### A7. Gamification & Shop
- [x] PASS — `/admin/badges` (200, `Badges - LSI Admin`)
- [x] PASS — `/admin/rewards` (200, `Rewards - LSI Admin`)
- [x] PASS — `/admin/merches` (200, `Merchandise - LSI Admin`)
- [x] PASS — `/admin/leaderboards` (200, `Leaderboards - LSI Admin`)

### A8. Billing & Revenue
- [x] PASS — `/admin/payments-sales` (200, `Payments & Sales - LSI Admin`; refund modal opens and submits)
- [x] PASS — `/admin/workspace-billing` (200 for Educator `e2e.educator.luav6@gmail.com`; 403 for Super Admin by design via `canAccess()`)
- [x] PASS — `/admin/workspace-locked` (403 for Super Admin by design via `canAccess()`)
- [x] PASS — `/admin/pricing-settings` (200, `Pricing & Trial Settings - LSI Admin`)
- [x] PASS — `/admin/vouchers` (200, `Vouchers - LSI Admin`)

### A9. Administration & System
- [x] PASS — `/admin/users` (200, `Users - LSI Admin`)
- [x] PASS — `/admin/admins` (200, `Admins - LSI Admin`)
- [x] PASS — `/admin/workspaces` (200, `Workspaces - LSI Admin`)
- [x] PASS — `/admin/workspace-overview` (200, `Workspace Overview - LSI Admin`)
- [x] PASS — `/admin/educator-requests` (200, `Educator Access Requests - LSI Admin`)
- [x] PASS — `/admin/support-tickets` (200, `Support Tickets - LSI Admin`)
- [x] PASS — `/admin/student-page-controls` (200, `Student Page Controls - LSI Admin`)
- [x] PASS — `/admin/seasonal-theme-settings` (200, `Seasonal Theme - LSI Admin`)
- [x] PASS — `/admin/adsense` (200, `AdSense - LSI Admin`)
- [x] PASS — `/admin/maintenance-settings` (200, `Maintenance Mode - LSI Admin`)
- [x] PASS — `/admin/backup-restore` (200, `Backup & Restore - LSI Admin`)
- [!] BLOCKED — Jobs Monitor (not separately clicked during route sweep; plugin registered with super-admin nav guard in `AdminPanelProvider`)

---

## Part B — User Side (Public, Auth, Student Portal & Settings)

### B1. Public & Marketing Pages
- [x] PASS — `/` (`Welcome`, 200)
- [x] PASS — `/about` (`About`, 200)
- [x] PASS — `/shop` (`Shop`, 200)
- [x] PASS — `/how-it-works` (`HowItWorks`, 200)
- [x] PASS — `/privacy` (`Privacy`, 200)
- [x] PASS — `/terms` (`Terms`, 200)
- [x] PASS — `/cookies` (`Cookies`, 200)
- [x] PASS — `/blog` (`Blog/Index`, 200)
- [x] PASS — `/blog/assessment-to-next-lesson` (`Blog/AssessmentToNextLesson`, 200)
- [x] PASS — `/blog/{slug}` (`Blog/Show`, invalid slug returns 404)
- [x] PASS — `/educator/onboarding` (GET 200)
- [x] PASS — `/certificate/{uuid}` (invalid UUID renders graceful `Certificate Not Found` UI, 200)
- [x] PASS — `/certificates/verify/{code}` (invalid code renders graceful `Certificate Not Found` UI, 200)
- [x] PASS — `/robots.txt` (200)
- [x] PASS — `/sitemap.xml` (200; note `<loc>` uses `APP_URL=http://localhost:9000` in `.env`)
- [x] PASS — `/favicon.png` (redirects to `/favicon.ico`, 200)
- [x] PASS — `/echo-ai.webmanifest` (200, valid JSON)
- [x] PASS — `/community.webmanifest` (200, valid JSON)
- [x] PASS — `/api/maintenance-status` (200, `{"enabled":false}`)

### B2. Authentication & Access Control
- [x] PASS — `/register` (empty/invalid email/mismatched password validation errors shown)
- [x] PASS — `/login` (bad credentials rejected with `"These credentials do not match our records."`; valid login works)
- [x] PASS — `/forgot-password` (page renders, invalid email triggers validation)
- [!] BLOCKED — `/auth/google/redirect` & `/auth/github/redirect` (external OAuth providers require live OAuth app credentials/consent)
- [x] PASS — Logout flow redirects cleanly
- [x] PASS — Banned user (`e2e-banned@example.test`) blocked on `/dashboard` by in-page `Access restricted` / `Account suspended` modal with ban reason & `Log out` button

### B3. Student Dashboard & Gamification
- [x] PASS — `/dashboard` (200, renders XP/Streak, LSI Pro Pass card, Leaderboard; 0 console errors)
- [!] BLOCKED — `POST /api/claim-xp` & `POST /api/claim-bonus-xp` & `POST /api/streak-restore` (raw POST fetch disallowed in browser sandbox; covered by existing app tests)
- [x] PASS — `GET /api/year-wrap/2026` (200 JSON)
- [x] PASS — `/leaderboard` (200) & `GET /api/leaderboard` (200 JSON)
- [!] BLOCKED — `POST /api/leaderboard/toggle-blur` (not clicked during sweep)
- [x] PASS — `/u/{user}` public profile (200, `E2E Student - Profile - LSI`)
- [x] PASS — `GET /api/dashboard-exams` (200 JSON)
- [!] BLOCKED — Notifications & onboarding tour API endpoints (not directly invoked outside modal dismissal)

### B4. Study, Courses, Library & Certificates
- [x] PASS — `/courses` redirects 301 to `/study`
- [x] PASS — `/study` (200, renders cleanly)
- [x] PASS — `/courses/{course}` & `/courses/{course}/lessons/{lesson}` (verified as section student `e2e-student@gmail.com` on `E2E Web Foundations`: Module 1 & Module 2 have NO paywall; completing Lesson 1 immediately unlocked Module 2 / Lesson 2)
- [x] PASS — `/library` (redirects to `/dashboard` for free guest student; HTTP 200 for section-enrolled student)
- [x] PASS — `/study/certificates` (200, `Certificates & Learner Badges - LSI`)

### B5. Assessments, Activities, Assignments & Grades
- [x] PASS — `/activities` & `/exams` (redirect to `/dashboard` for free guest student; HTTP 200 for section-enrolled student)
- [x] PASS — `/exams/{exam}` (verified end-to-end with `E2E Midterm Exam` created via the new 3-tab Admin Exam Builder: started `Part I - Quick Check`, answered both questions, submitted, score `2 / 2 pts`, earned `+10` completion & `+5` on-time XP)
- [x] PASS — `/assignments` (redirects to `/dashboard` for free guest student; HTTP 200 for section-enrolled student; `E2E Lab Activity 1` displays, file upload modal opens, `Submit assignment` stays disabled without a file)
- [x] PASS — `/grades` (redirects to `/dashboard` for free guest student; HTTP 200 for section-enrolled student)
- [x] PASS — `/calendar` (redirects to `/dashboard` for free guest student; HTTP 200 for section-enrolled student)

### B6. Community, NGL, Chats & Support
- [x] PASS — `/community` (200, `Community Lounge is Invite-Only` for uninvited student)
- [x] PASS — `/community/join/INVALID-E2E-TOKEN` (gracefully redirects to `/community`)
- [x] PASS — `/ngl` (200) & `GET /api/ngl` (200 JSON; empty/whitespace validation keeps submit button disabled)
- [x] PASS — `/chats` (gracefully redirects to `/dashboard` for free guest student)
- [x] PASS — `/api/ai-actions` (403 JSON for non-admin student)
- [x] PASS — `/support` (200; empty ticket validation PASS; created `"E2E Support Test"` ticket and quota decremented `3 → 2`)

### B7. Settings
- [x] PASS — `/settings` redirects to `/settings/profile`
- [x] PASS — `/settings/profile` (200, form renders cleanly; email updated cleanly to `e2e-student@gmail.com`)
- [x] PASS — `/settings/password` (wrong current password rejected with `"The password is incorrect."`)
- [x] PASS — `/settings/billing` (200, shows Free Tier before checkout, paid receipt after Polar checkout, and `₱0` receipt after voucher redemption)
- [x] PASS — `/settings/connected-accounts` (200)
- [x] PASS — `/settings/appearance` (200)
- [x] PASS — `/settings/two-factor` (password confirmation prompt worked → 200)

---

## Part C — Payments End-to-End (Polar Sandbox)

### C1. Vouchers
- [x] PASS — `POST /vouchers/preview` with invalid code (`INVALID-E2E`) returns HTTP 422 JSON and displays `"Invalid voucher code."` in UI
- [x] PASS — `POST /vouchers/preview` with valid voucher (`E2E-FREE-100`) returns HTTP 200 discount preview (`100% Off · ₱499 → ₱0 (Free)`)
- [x] PASS — 100% free voucher instant unlock on `e2e-voucher@example.test` grants `has_paid_course_access = true`, shows `UNLOCKED` Pro Pass on `/dashboard`, and records `INV-2026-000018` (`₱0`, `Voucher · E2E-FREE-100`, `VCH-2026-XADIRIO0`) on `/settings/billing`

### C2. Course Access Checkout (LSI Pro)
- [x] PASS — `POST /courses/access/checkout` redirects to Polar Sandbox (`https://sandbox.polar.sh/checkout/polar_c_LCA71eFkb65TyCFi0n0BNE2VjzvUVVgCuk6XT0XLjgi`, `$8.91` for `₱499`)
- [x] PASS — Email validation: Polar rejects `.test` and `@example.com` domains with 422; app shows friendly error message instead of 500
- [x] FIXED — Cancel flow (`GET /courses/access/checkout/cancel`) now shares `paymentNotice` via `HandleInertiaRequests.php` and renders dismissible `"Checkout canceled"` banner on `/study` (`f0267bd7`)
- [!] BLOCKED — Failed card test (`4000 0000 0000 0002`) in Polar Sandbox (embedded `js.stripe.com` card iframe is blocked from automated entry by browser payment guard)
- [x] PASS — Successful card payment in Polar Sandbox (completed by user in browser pane) redirected back, set `has_paid_course_access = true`, created `PaymentTransaction #17` (`INV-2026-000017`, `Polar`, `paid`, `₱499` / `$8.91 USD`, ref `bb277d68-10ba-41c5-9990-94e11e48e8e6`), showed `PRO` / `LSI Pro · Lifetime Active` on `/dashboard`, and displayed receipt on `/settings/billing`

### C3. Certificate Release Checkout
- [!] BLOCKED — No eligible course certificates in local DB; covered by Pest tests (`PolarCheckoutAndRefundTest.php`, 7 passed)

### C4. Workspace Seats Checkout (Admin)
- [x] PASS — Non-admin `POST /admin/workspace-seats/checkout` returns 403 (covered by `WorkspaceSeatStripeCheckoutTest.php`)
- [x] PASS — Educator `/admin/workspace-billing` renders cleanly (200, 0 console errors; plan summary, seat count, duration slider `1m–12m`, `Pay ₱241 via Polar` button)
- [x] PASS — Admin cancel flow (`GET /admin/workspace-seats/checkout/cancel`) redirects cleanly back to `/admin/workspace-billing` (200, 0 errors)
- [!] BLOCKED — Live Polar Sandbox card payment for workspace seats (requires user card entry in browser pane; covered by `WorkspaceSeatStripeCheckoutTest.php`)

### C5. Polar Webhooks (`POST https://luav6.test/webhooks/polar`)
- [x] PASS — Missing/invalid signature returns 403
- [x] PASS — Valid Standard Webhooks signed `order.paid` (course_access) returns 202 and grants access
- [x] PASS — Duplicate `order.paid` is idempotent (still 1 transaction)
- [x] PASS — Valid signed `order.refunded` (partial refund) returns 202 and keeps access active
- [x] PASS — Valid signed `order.refunded` (full refund) returns 202, marks transaction `refunded`, and revokes access
- [x] PASS — `certificate_release` & `workspace_seats` webhook fulfillment covered by Pest tests (41/41 passed, 370 assertions)

### C6. Refunds & Subscriptions
- [x] PASS — Live Polar Sandbox Admin Refund on `INV-2026-000017` via `/admin/payments-sales`: returned toast `"Refund processed — Refund issued via Polar (56edfafa-7568-402e-b953-6c1908f7468c) and access revoked."`, status updated to `refunded` (persists across reload), and student access revoked (`has_paid_course_access = false`, `/settings/billing` shows `Free Tier` + `refunded` receipt)
- [x] FIXED — `PolarCheckoutService::findOrder()` now throws a clear `RuntimeException` on HTTP 401/403 instead of returning `null` and displaying the misleading `"No Polar order was found"` message (`96634964`)
- [x] PASS — Refund replay rejection verified live in browser (`GET /courses/access/checkout/success?checkout_id=bb277d68-10ba-41c5-9990-94e11e48e8e6` redirected to `/study` without re-granting access) + Pest suite (`7 passed, 57 assertions`)
- [N/A] Recurring subscription cancel: Codebase uses one-time Polar Checkout sessions only (no subscription models, endpoints, or cancel routes exist)

---

## Bugs Found & Fixed Log

| # | Area | Bug Description | Severity | Status | Commit |
| --- | --- | --- | --- | --- | --- |
| 1 | Study / Payments | `HandleInertiaRequests.php` did not share flashed `paymentNotice` and `Study/Index.vue` did not render it, silently dropping the `"Checkout canceled"` banner after canceling Polar checkout without a `course_uuid`. | Medium | FIXED & verified in browser + Pest | `f0267bd7` |
| 2 | Polar Refunds | `PolarCheckoutService::findOrder()` returned `null` for HTTP 401/403 responses from Polar, causing `refundTransaction()` to report `"No Polar order was found for this payment"` instead of surfacing the missing `orders:read` token scope. | High | FIXED & verified in Pest | `96634964` |
| 3 | Admin Exam Builder | `ExamForm.php` was a single long scrolling form with collapsed sets; simplified into 3 tabs (`Basics & Schedule`, `Questions`, `Settings & Access`) with expanded single set, smart question labels, cloneable questions, collapsible optional image upload, live question badge, and auto-seeded `Multiple Choice` (2 slots) & `True/False` (`True`/`False`) choices (handling Filament's blank default repeater row). | UX / Enhancement | FIXED & verified in browser + 144 Exam Pest tests | (this commit) |

### Additional UX Observations (No Code Change Made)
- For section-enrolled students (`e2e-student@gmail.com` in `E2E BSIT 3A`), `/settings/profile` correctly shows `Class Section Access: Included · Free`, while `/dashboard` (`LSI Pro Pass`) and `/settings/billing` (`Free Tier · Upgrade once for ₱499...`) still display the Pro upgrade prompt.
- On `/admin/exams/create`, entering `Starts At` in UTC vs student PHT (`+8h`) shifted the displayed opening time — worth double-checking timezone display label on the picker.
- On `/activities`, the completed exam card button says `Results locked` even though `/exams/{uuid}` displays `Score: 2 / 2 pts`.

### Non-code Observations (No Code Change Made)
- Polar Sandbox Organization Access Token scopes were updated by the user during testing — live refund now succeeds! Make sure your **Production** Polar Organization Access Token also has `orders:read` and `refunds:write` / `refunds:read` enabled.
- Polar API rejects `.test` and `@example.com` email domains during checkout creation (HTTP 422); the app handles this gracefully with a friendly message.
- `APP_URL` in `.env` is `http://localhost:9000` while Herd serves `https://luav6.test`, so `/robots.txt` and `/sitemap.xml` emit `http://localhost:9000` URLs locally.
- Admin AI Copilot drawer logged 404 calls for a stale chat UUID (`01a2b1ed-...`) before falling back to empty state.
- Background `POST /csp/report` hit HTTP 429 rate limits during rapid multi-page navigation sweeps.
