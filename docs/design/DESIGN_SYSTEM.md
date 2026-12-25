# LSI Design System

This document defines the unified design system and Apple HIG–inspired UI/UX standards across **Learning Systems Intelligence (LSI)** — covering the public marketing site, authentication screens, student portal, learning/examination interfaces, and Filament administration panel.

## 1. Design Vision & References

LSI communicates **clarity, intelligence, simplicity, professionalism, reliability, approachability, consistency, and attention to detail**.

| Reference | Principle Adopted |
|---|---|
| Apple HIG | Interaction clarity, hierarchy, feedback, user control, accessibility |
| Linear | Focused productivity layouts and calm navigation |
| Apple | Restrained typography, generous spacing, subtle borders over heavy shadows |
| Stripe | Scannable dashboards, tabular numerals, clear status presentation |
| Modern SaaS | Intentional Desktop / Tablet / Mobile breakpoints |

LSI maintains its own warm **cream / espresso / terracotta** identity rather than copying any reference product.

## 2. Apple HIG Principles in Practice

1. **Clarity** — Every page opens with a clear title, concise context, and unmistakable primary action. Ambiguous icon-only controls carry accessible labels and tooltips.
2. **Consistency** — Student pages share `resources/css/app.css` semantic tokens and `resources/js/components/ui/*` primitives; Filament admin shares the same warm palette via `AdminPanelProvider.php` and `resources/css/filament/admin/theme.css`.
3. **Feedback** — Saves, quiz submissions, item completions, section joins, checkouts, and certificate renders show explicit pending, success, or recoverable error feedback.
4. **User Control** — Destructive actions use confirmation dialogs (`LogoutConfirmationModal`, Filament delete confirmations), forms retain recoverable error messages, and certificate/exam flows show explicit status.
5. **Accessibility (WCAG 2.2 AA)** — Semantic colors meet `>= 4.5:1` text contrast, keyboard `:focus-visible` outlines use `var(--color-brand)`, primary touch targets target `44 × 44px`, and both the student CSS and Filament admin theme respect `prefers-reduced-motion`.

## 3. Centralized Design Tokens

Source of truth:
- **Student & public app**: `resources/css/app.css` (`@theme`, `.dark`, `:root[data-theme-preset='default']`)
- **Filament admin panel**: `app/Providers/Filament/AdminPanelProvider.php` + `resources/css/filament/admin/theme.css`

### 3.1 Color Tokens

| Semantic Token | Light (Cream) | Dark (Warm Espresso) | Usage |
|---|---|---|---|
| `--color-background` | `#f5f0e8` | `#1a1410` | App canvas background |
| `--color-card` / `--color-popover` | `#faf7f2` | `#221c18` | Primary surfaces, cards, dialogs |
| `--color-surface-elevated` | `#ffffff` | `#2a231e` | Elevated popovers, nested focus cards |
| `--color-foreground` | `#1a1a1e` | `#f5f0eb` | Primary text |
| `--color-muted` / `--color-secondary` | `#ebe5dc` | `#2a2420` | Subtle fills, badges, table headers |
| `--color-muted-foreground` | `#635e57` *(5.66:1 AA)* | `#a09890` *(6.42:1 AA)* | Secondary body copy, captions, labels |
| `--color-border` / `--color-input` | `#e0dbd3` | `#3a322c` | Restrained 1px borders and dividers |
| `--color-brand` | `#d97757` | `#d97757` | Terracotta brand accent, icons, focus rings, progress fills |
| `--color-brand-soft` | `#fbeee7` | `#2a1d18` | Soft accent wash for heroes and active chips |
| `--color-brand-strong` | `#a94626` *(5.47:1 AA)* | `#f0a184` *(8.13:1 AA)* | AA-compliant brand text on card/background |
| `--color-success` | `#15803d` *(4.69:1 AA)* | `#34d399` *(8.76:1 AA)* | Completed lessons, verified certificates, pass states |
| `--color-warning` | `#b45309` *(4.70:1 AA)* | `#fbbf24` *(10.09:1 AA)* | Pending actions, paywall notices, urgent deadlines |
| `--color-info` | `#0369a1` *(5.55:1 AA)* | `#38bdf8` *(7.86:1 AA)* | Informational hints and neutral callouts |
| `--color-destructive` | `#ef4444` | `#ef4444` | Destructive actions and error states |

> **Contrast rule**: Always use `text-brand-strong` (not `text-brand`) for normal-sized text on light surfaces, and prefer `bg-foreground text-background` or `#a94626` with white text for high-contrast buttons.

### 3.2 Typography

- **Sans**: `Inter, ui-sans-serif, system-ui, sans-serif` (UI chrome, headings, body)
- **Serif**: `Georgia, Cambria, 'Times New Roman', Times, serif` (editorial accents, paper exam mode, certificate student names)
- **Mono**: `'JetBrains Mono', 'Fira Code', ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, monospace` (certificate IDs, verification codes, join codes, numeric alignment)
- Use `tabular-nums` on all scores, timers, XP totals, rankings, progress percentages, and lesson durations.

### 3.3 Elevation, Radius & Motion

| Token | Light | Dark | Usage |
|---|---|---|---|
| `--radius-xl` | `1rem` | `1rem` | Cards, buttons, inputs |
| `--radius-2xl` | `1.5rem` | `1.5rem` | Hero surfaces, dialogs, modals |
| `--shadow-subtle` | `0 1px 2px rgb(26 20 16 / 0.05)` | `0 1px 2px rgb(0 0 0 / 0.28)` | Subtle interactive cards |
| `--shadow-card` | `0 4px 16px -8px rgb(26 20 16 / 0.10)` | `0 8px 24px -12px rgb(0 0 0 / 0.45)` | Hover/raised containers |
| `--shadow-modal` | `0 24px 64px -20px rgb(26 20 16 / 0.28)` | `0 28px 72px -20px rgb(0 0 0 / 0.65)` | Dialogs and sheets |
| `--duration-fast` | `150ms` | `150ms` | Hover, press, tab switches |
| `--duration-base` | `220ms` | `220ms` | Modals, accordions, reveals |
| `--ease-apple` | `cubic-bezier(0.22, 1, 0.36, 1)` | `cubic-bezier(0.22, 1, 0.36, 1)` | Calm deceleration curve |

### 3.4 Reduced Motion & Low-End Device Guard

- Both `resources/css/app.css` and `resources/css/filament/admin/theme.css` include `@media (prefers-reduced-motion: reduce)` rules.
- `html[data-low-end]` in `resources/css/app.css` collapses transitions/animations to `0.01ms` on constrained devices. Per `.ai/rules/css.md`, any element that must continue animating uses the `:not()` exclusion list rather than `revert`.

## 4. Filament Admin Panel Integration

- **Brand name**: `LSI Admin` (`app/Providers/Filament/AdminPanelProvider.php`).
- **Palette**: `primary` uses LSI terracotta (`Color::hex('#d97757')`); `gray` uses warm `Color::Stone`.
- **Surfaces**: `.fi-body`, `.fi-sidebar`, `.fi-topbar`, `.fi-section`, `.fi-ta-ctn`, and `.fi-wi-stats-overview-stat` use `#f5f0e8` / `#faf7f2` / `#e0dbd3` in Light mode and `#1a1410` / `#221c18` / `#3a322c` in Dark mode — matching the student portal with zero cold blue/black drift.
- **Navigation calm**: Removed horizontal `translateX(2px)` hover jitter on `.fi-sidebar-item-btn:hover` in favor of subtle background tint feedback.
- **Responsive grid**: `AdminDashboard::getColumns()` stays single-column below `xl` (`1280px`) so full-width widgets never squeeze side-by-side (covered by `tests/Feature/AdminDashboardLayoutTest.php`).

## 5. Theme Presets

In addition to Default Light/Dark, `resources/css/app.css` defines optional presets via `data-theme-preset` (e.g., `forest`, etc.) and `.theme-about`. All presets override the same semantic `--color-*` variables so components adapt automatically without hardcoded colors.

## 6. Content & Microcopy Standards

- Prefer plain, calm language for students:
  - *"Something went wrong. Please try again."* instead of *"An unexpected exception has occurred."*
  - *"Your changes have been saved."* instead of *"Resource successfully persisted."*
- Keep feature naming consistent across roles: **Activity Hub**, **Study**, **Courses**, **Certificates**, **Library Hub**, **Grades**, **Sections**.
- Never fabricate placeholder statistics or imply an answer is saved before server confirmation.
