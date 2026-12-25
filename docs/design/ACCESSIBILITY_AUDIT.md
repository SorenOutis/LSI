# LSI Accessibility Audit (WCAG 2.2 AA)

Audit of contrast, keyboard navigation, focus visibility, touch targets, motion preferences, and semantics across LSI.

## 1. Color Contrast Ratios (Computed)

| Pair | Hex Ratio | Result | Status |
|---|---|---|---|
| Light `foreground` on `background` | `#1a1a1e` on `#f5f0e8` | **15.29:1** | AA / AAA Pass |
| Light `foreground` on `card` | `#1a1a1e` on `#faf7f2` | **16.23:1** | AA / AAA Pass |
| Light `muted-foreground` *(before)* | `#7a756e` on `#f5f0e8` | 4.03:1 | **FAIL (normal text)** |
| Light `muted-foreground` *(after)* | `#635e57` on `#f5f0e8` | **5.66:1** | **AA Pass** |
| Light `muted-foreground` on `card` | `#635e57` on `#faf7f2` | **6.01:1** | **AA Pass** |
| Light `muted-foreground` on `muted` | `#635e57` on `#ebe5dc` | **5.13:1** | **AA Pass** |
| Light `brand-strong` *(before)* | `#c05a38` on `#faf7f2` | 4.13:1 | **FAIL (normal text)** |
| Light `brand-strong` *(after)* | `#a94626` on `#faf7f2` | **5.47:1** | **AA Pass** |
| Light `white` on `brand-strong` | `#ffffff` on `#a94626` | **5.85:1** | **AA Pass** |
| Light `success` on `card` | `#15803d` on `#faf7f2` | **4.69:1** | **AA Pass** |
| Light `warning` on `card` | `#b45309` on `#faf7f2` | **4.70:1** | **AA Pass** |
| Light `info` on `card` | `#0369a1` on `#faf7f2` | **5.55:1** | **AA Pass** |
| Dark `foreground` on `background` | `#f5f0eb` on `#1a1410` | **16.11:1** | AA / AAA Pass |
| Dark `foreground` on `card` | `#f5f0eb` on `#221c18` | **14.87:1** | AA / AAA Pass |
| Dark `muted-foreground` on `background` | `#a09890` on `#1a1410` | **6.42:1** | **AA Pass** |
| Dark `muted-foreground` on `card` | `#a09890` on `#221c18` | **5.92:1** | **AA Pass** |
| Dark `brand-strong` on `card` | `#f0a184` on `#221c18` | **8.13:1** | **AA Pass** |
| Dark `success` on `card` | `#34d399` on `#221c18` | **8.76:1** | **AA Pass** |
| Dark `warning` on `card` | `#fbbf24` on `#221c18` | **10.09:1** | **AA Pass** |
| Dark `info` on `card` | `#38bdf8` on `#221c18` | **7.86:1** | **AA Pass** |

## 2. Keyboard Navigation & Focus Visibility

- Global `@layer base` `:focus-visible` rule added in `resources/css/app.css` draws a crisp `2px solid var(--color-brand)` outline with `2px` offset across links, buttons, inputs, selects, textareas, `[role='button']`, and focusable elements.
- Dialogs (`ui/dialog`, `CoursePaywallModal.vue`, `Certificates.vue` preview modal) support Escape dismissal, labeled titles (`aria-labelledby`), and proper close buttons (`aria-label`).

## 3. Touch Target Sizes (`390×844` Measured)

- Student header actions (`Toggle sidebar`, `Notifications`, `Switch to dark mode`, `User menu`): **`44×44px`** (Pass).
- Student bottom navigation (`Home`, `Activity Hub`, `Study`, `Chats`): **`56px`** height; `More pages`: **`48px`** height (Pass).
- Login submit button: **`308×44px`** (Pass).
- Welcome header `Toggle Theme` & `Open Menu`: updated to **`44×44px`** (`min-h-11 min-w-11`) (Pass).
- Course Paywall Modal submit & tab buttons: `min-h-10`–`min-h-11` (`40–44px`) (Pass).
- Filament mobile topbar (`Bot Operations`, `Echo AI`): updated to compact icon-only triggers (`36×36px`) with descriptive `aria-label` and `title` to prevent right-edge clipping on `390px`.

## 4. Motion & Reduced Motion

- Student CSS (`resources/css/app.css`) honors `@media (prefers-reduced-motion: reduce)` and `html[data-low-end]` guards.
- Filament admin CSS (`resources/css/filament/admin/theme.css`) now also includes `@media (prefers-reduced-motion: reduce)` collapsing animations and transitions to `0.01ms`.
- Removed sidebar hover `translateX(2px)` jitter in Filament admin.

## 5. Remaining Accessibility Checks

- Audit chart text summaries for `GradeDistributionChart` and Filament chart widgets when adding new data visualizations.
- Ensure any newly authored interactive modals avoid stacking Radix dialogs simultaneously over onboarding overlays (already mitigated in `Dashboard.vue`).
- Use `text-brand-strong` rather than `text-brand` whenever rendering body-sized terracotta links or labels in Light mode.
