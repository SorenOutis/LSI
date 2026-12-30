# End-to-End Test Plan

**Branch:** `test/e2e-full-audit`
**Environment:** Local (`http://localhost:9000`, `APP_ENV=local`, SQLite)
**Payments:** Polar Sandbox (`https://sandbox-api.polar.sh`)
**Legend:** `[ ]` Pending · `[x] PASS` Verified passing · `[x] FIXED` Bug found, fixed, retested & committed · `[!] BLOCKED` Cannot complete (reason noted) · `[N/A]` Not applicable in codebase

---

## Roles & Access Matrix

| Role | Account | Expected Access |
| --- | --- | --- |
| Guest | (unauthenticated) | Public pages, auth pages, certificate verify; redirected from `/dashboard`, `/admin`, `/settings/*` |
| Verified Student (Free) | `e2e-student@example.test` | Student portal, Module 1 / free study; blocked from `/admin` (403), `/admin/exams/*` (403), Modules 2+ (paywall) |
| Verified Student (Paid / LSI Pro) | `e2e-pro@example.test` (or unlocked during Polar checkout) | Full student portal + Modules 2+ unlocked; still blocked from `/admin` (403) |
| Banned Student | `e2e-banned@example.test` | Redirected by `banned.redirect` middleware away from authenticated student pages |
| Workspace Admin / Educator | `e2e-educator@example.test` | `/admin` scoped to own workspace; blocked/hidden from super-admin-only pages & resources |
| Super Admin | `e2e-superadmin@example.test` | Full access to `/admin`, all resources, system settings, payments/refunds, jobs monitor |

---

## Part A — Admin Side (`/admin` Filament 5 Panel & Custom Admin Routes)

### A1. Admin Auth & Permissions
- [ ] Unauthenticated visit to `/admin` redirects to `/admin/login`
- [ ] `/admin/login` rejects invalid credentials with validation error
- [ ] Normal student (`e2e-student@example.test`) attempting `/admin` gets 403
- [ ] Normal student attempting `/admin/exams/submissions` gets 403
- [ ] Normal student attempting `/admin/graphify/view` gets 403
- [ ] Normal student attempting `POST /admin/workspace-seats/checkout` gets 403
- [ ] Educator (`e2e-educator@example.test`) can log in to `/admin` and see scoped dashboard
- [ ] Educator blocked/hidden from `/admin/admins`
- [ ] Educator blocked/hidden from `/admin/workspaces`
- [ ] Educator blocked/hidden from `/admin/pricing-settings`
- [ ] Educator blocked/hidden from `/admin/maintenance-settings`
- [ ] Educator blocked/hidden from `/admin/backup-restore`
- [ ] Educator blocked/hidden from `/admin/adsense`
- [ ] Educator blocked/hidden from `/admin/educator-requests`
- [ ] Educator blocked/hidden from `/admin/platform-graph`
- [ ] Super Admin (`e2e-superadmin@example.test`) can log in to `/admin`

### A2. Admin Dashboard & Global Chrome
- [ ] `/admin` dashboard loads without 500s or JS console errors
- [ ] All dashboard widgets render on scroll (lazy widgets included)
- [ ] Command Center, Analytics Overview, Neuron Usage, Season Progress, Activity Trend, Exam Performance, Activity Feed, Latest Submissions, Top Students, Section Comparison, Student Risk, Quick Actions, Recent Support Tickets
- [ ] Workspace switcher / header triggers (Plan trigger, Bot Operations trigger, AI Copilot trigger)
- [ ] Sidebar navigation groups expand/collapse cleanly

### A3. Academics Resources
- [ ] `/admin/courses` (list, search, create validation, create, edit, delete test record)
- [ ] `/admin/course-modules/{record}/edit` (edit view renders)
- [ ] `/admin/lessons/{record}/edit` (edit view renders)
- [ ] `/admin/study-decks` (list, search, preview, insights, create validation, create, edit, delete test record)
- [ ] `/admin/study-deck-categories` (list, create validation)
- [ ] `/admin/learning-materials` (list, create validation)
- [ ] `/admin/learning-material-categories` (list, create validation)
- [ ] `/admin/sections` (list, create validation, create/edit/delete test record)
- [ ] `/admin/seasons` (list, create validation)

### A4. Assessments & Grading
- [ ] `/admin/exams` (list, search, create validation)
- [ ] `/admin/exam-submissions` (list, search, monitor page, ai-feedback progress page)
- [ ] `/admin/assignments` (list, create validation)
- [ ] `/admin/activity-tasks` (list, create validation)
- [ ] `/admin/grades` (list, create validation)
- [ ] `/admin/grading-sheet-workspace` (page loads cleanly)
- [ ] `/admin/student-course-progress` (page loads cleanly)
- [ ] `/admin/course-certificates` (list, create validation)
- [ ] `/admin/exams/submissions` (custom controller route)
- [ ] `/admin/exams/{exam}/submissions` (custom controller route)
- [ ] `/admin/exams/{exam}/answer-report` (custom controller route)

### A5. AI Studio
- [ ] `/admin/ai-chat` (page loads cleanly)
- [ ] `/admin/ai-assistant-app` (page loads cleanly)
- [ ] `/admin/ai-settings` (page loads cleanly)
- [ ] `/admin/ai-usage-dashboard` (page loads cleanly)
- [ ] `/admin/ai-daily-reports` (page loads cleanly)
- [ ] `/admin/ai-question-drafts` (list loads cleanly)
- [ ] `/admin/ai-essay-feedback-drafts` (list loads cleanly)
- [ ] `/admin/echo-unmatched-prompts` (list loads cleanly)
- [ ] `/admin/platform-ai-bots` (list + operations page)
- [ ] `/admin/platform-graph` (page loads cleanly)
- [ ] `/admin/graphify/view` (custom route loads cleanly)

### A6. Community
- [ ] `/admin/announcements` (list, create validation, create, edit, delete test record)
- [ ] `/admin/community-posts` (list loads cleanly)
- [ ] `/admin/community-stories` (list loads cleanly)
- [ ] `/admin/community-featured` (list loads cleanly)
- [ ] `/admin/community-invites` (page loads cleanly)
- [ ] `/admin/ngl-messages` (list loads cleanly)
- [ ] `/admin/community-settings` (`LoungeSettings` page loads cleanly)
- [ ] `/admin/profile-music-tracks` (list loads cleanly)

### A7. Gamification & Shop
- [ ] `/admin/badges` (list, create validation)
- [ ] `/admin/rewards` (list, create validation)
- [ ] `/admin/merches` (list, create validation)
- [ ] `/admin/leaderboards` (page loads cleanly)

### A8. Billing & Revenue
- [ ] `/admin/payments-sales` (list, stats, filters, refund action visibility)
- [ ] `/admin/workspace-billing` (plan summary, duration selector, seat count, checkout trigger)
- [ ] `/admin/workspace-locked` (page renders cleanly)
- [ ] `/admin/pricing-settings` (page loads cleanly)
- [ ] `/admin/vouchers` (list, create validation, create test voucher, view, edit, delete)

### A9. Administration & System
- [ ] `/admin/users` (list, search, view, edit, create validation)
- [ ] `/admin/admins` (list, create validation)
- [ ] `/admin/workspaces` (list, create validation)
- [ ] `/admin/workspace-overview` (page loads cleanly)
- [ ] `/admin/educator-requests` (page loads cleanly)
- [ ] `/admin/support-tickets` (list, view, edit, reply)
- [ ] `/admin/student-page-controls` (page loads cleanly)
- [ ] `/admin/seasonal-theme-settings` (page loads cleanly)
- [ ] `/admin/adsense` (page loads cleanly)
- [ ] `/admin/maintenance-settings` (page loads cleanly)
- [ ] `/admin/backup-restore` (page loads cleanly)
- [ ] Jobs Monitor (super admin only)

---

## Part B — User Side (Public, Auth, Student Portal & Settings)

### B1. Public & Marketing Pages
- [ ] `/` (`Welcome`)
- [ ] `/about` (`About`)
- [ ] `/shop` (`Shop`)
- [ ] `/how-it-works` (`HowItWorks`)
- [ ] `/privacy` (`Privacy`)
- [ ] `/terms` (`Terms`)
- [ ] `/cookies` (`Cookies`)
- [ ] `/blog` (`Blog/Index`)
- [ ] `/blog/assessment-to-next-lesson` (`Blog/AssessmentToNextLesson`)
- [ ] `/blog/{slug}` (`Blog/Show`, valid + invalid 404)
- [ ] `/educator/onboarding` (GET, POST request bad input + happy path)
- [ ] `/certificate/{uuid}` (valid if exists / invalid 404)
- [ ] `/certificates/verify/{code}` (invalid code handling)
- [ ] `/robots.txt`
- [ ] `/sitemap.xml`
- [ ] `/favicon.png`
- [ ] `/echo-ai.webmanifest`
- [ ] `/community.webmanifest`
- [ ] `/api/maintenance-status`

### B2. Authentication & Access Control
- [ ] `/register` (bad input validation + valid new test account)
- [ ] `/login` (bad credentials + valid student login)
- [ ] `/forgot-password` (page renders + bad/valid email handling)
- [ ] `/auth/google/redirect` & `/auth/github/redirect` (redirect/graceful handling)
- [ ] Logout flow redirects cleanly
- [ ] Banned user (`e2e-banned@example.test`) blocked from `/dashboard` by `banned.redirect`

### B3. Student Dashboard & Gamification
- [ ] `/dashboard` (loads without errors, widgets render)
- [ ] `POST /api/claim-xp` (daily XP claim)
- [ ] `POST /api/claim-bonus-xp` (bonus XP claim)
- [ ] `POST /api/streak-restore` (bad/valid request handling)
- [ ] `GET /api/year-wrap/2026`
- [ ] `/leaderboard` & `GET /api/leaderboard`
- [ ] `POST /api/leaderboard/toggle-blur`
- [ ] `/u/{user}` public profile (follow/unfollow, kudos, `GET /users/{user}/xp-history`)
- [ ] Notifications (`markAsRead`, `markAllAsRead`)
- [ ] Onboarding tours (`POST/DELETE /onboarding/{tour}`)

### B4. Study, Courses, Library & Certificates
- [ ] `/courses` redirects 301 to `/study`
- [ ] `/study` (catalog loads cleanly)
- [ ] `/study/setup` (POST setup preferences)
- [ ] `/study/decks/{deck}` (deck show, start session, answer card, abandon)
- [ ] Study practice mode (`/study/practice/{session}`: start, hint, check, submit, retry)
- [ ] `/courses/{course}` (show course, paywall state for free user on Module 2+)
- [ ] `/courses/{course}/lessons/{lesson}` (lesson view, complete item/lesson, quiz, note, progress)
- [ ] `/library` & `/library/{material}/file`
- [ ] `/study/certificates` (index, render, download)

### B5. Assessments, Activities, Assignments & Grades
- [ ] `/activities` & `/exams` (`GET /api/activities`, `GET /api/exams`)
- [ ] `/exams/{exam}` (show, startPart, saveAnswers, submitPart, partStatus, review)
- [ ] `/assignments` (list, submit bad/valid input, group candidates/invites)
- [ ] `/grades` & `GET /api/grades`
- [ ] `/calendar`

### B6. Community, NGL, Chats & Support
- [ ] `/community` (feed loads, create empty post validation, create post, like, bookmark, comment, delete test post)
- [ ] `/community/presence`
- [ ] `/community/stories` (archive/view)
- [ ] `/community/join/{token}` (invalid token handling)
- [ ] `/ngl` & `GET /api/ngl` (feed, post bad/valid input, like)
- [ ] `/chats` & `/api/chats` (create session, search, mentions, preferences, send/stream, delete)
- [ ] `/api/ai-actions` (index returns clean JSON)
- [ ] `/support` (list, submit bad/valid ticket, reply)

### B7. Settings
- [ ] `/settings` redirects to `/settings/profile`
- [ ] `/settings/profile` (update profile happy path + bad input)
- [ ] `/settings/password` (wrong current password validation + valid update)
- [ ] `/settings/billing` (renders payment history & status)
- [ ] `/settings/connected-accounts`
- [ ] `/settings/appearance`
- [ ] `/settings/two-factor`

---

## Part C — Payments End-to-End (Polar Sandbox)

### C1. Vouchers
- [ ] `POST /vouchers/preview` with invalid/expired code returns error
- [ ] `POST /vouchers/preview` with valid test voucher returns discount preview
- [ ] 100% free voucher instant unlock on a test student account grants course access + records redemption

### C2. Course Access Checkout (LSI Pro)
- [ ] `POST /courses/access/checkout` redirects to Polar Sandbox (`sandbox.polar.sh`)
- [ ] Cancel flow (`GET /courses/access/checkout/cancel`) shows notice, does NOT grant access
- [ ] Failed card in Polar Sandbox (`4000 0000 0000 0002`) rejected, does NOT grant access
- [ ] Success card in Polar Sandbox (`4242 4242 4242 4242`) redirects to `success`, grants `has_paid_course_access = true`, creates `PaymentTransaction`, unlocks Modules 2+, visible in `/settings/billing`

### C3. Certificate Release Checkout
- [ ] `POST /study/certificates/{certificate}/checkout` cancel flow does NOT release certificate
- [ ] Polar Sandbox success flow releases certificate & enables download

### C4. Workspace Seats Checkout (Admin)
- [ ] Non-admin `POST /admin/workspace-seats/checkout` returns 403
- [ ] Admin cancel flow returns to `/admin/workspace-billing` without extending plan
- [ ] Polar Sandbox success flow updates workspace seats/plan & shows confirmation

### C5. Polar Webhooks (`POST /webhooks/polar`)
- [ ] Missing/invalid signature returns 403
- [ ] Valid Standard Webhooks signed `order.paid` (course_access) returns 202 and grants access idempotently
- [ ] Valid signed `order.paid` (certificate_release) returns 202 and releases certificate
- [ ] Valid signed `order.paid` (workspace_seats) returns 202 and grants workspace plan
- [ ] Valid signed `order.refunded` (full refund) returns 202 and revokes access
- [ ] Valid signed `order.refunded` (partial refund) returns 202 and keeps access active

### C6. Refunds & Subscriptions
- [ ] Admin refund via `/admin/payments-sales` refunds Polar Sandbox order, marks transaction `refunded`, revokes access
- [ ] Replaying checkout success URL for a refunded transaction is rejected
- [N/A] Recurring subscription cancel: Codebase uses one-time Polar Checkout sessions only (no subscription models, endpoints, or cancel routes exist)

---

## Bugs Found & Fixed Log

| # | Area | Bug Description | Severity | Status | Commit |
| --- | --- | --- | --- | --- | --- |
| — | — | None recorded yet | — | — | — |
