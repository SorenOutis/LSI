# LSI Responsive Audit

Live browser measurements across `https://luav6.test` on **Desktop (`1440×900`)**, **Tablet (`768×1024`)**, and **Mobile (`390×844`)**.

## Summary Matrix

| Page | Desktop (`1440×900`) | Tablet (`768×1024`) | Mobile (`390×844`) | Status |
|---|---|---|---|---|
| `/` (Welcome) | `1425px` body, `x=0`, Light & Dark OK | — | `375px` body, `x=0` | Pass (see notes on `100vw` section `04`; header buttons fixed to `44×44px`) |
| `/login` | `1440px` body, `x=0` | — | `390px` body, `x=0`, submit `308×44px` | Pass |
| `/dashboard` | `1425px` body, `x=0` | `753px` body, `x=0`, sidebar collapsed | `375px` body, `x=0`, header `44×44px`, bottom nav `48–56px` | Pass (minor FAB overlap on Level card noted) |
| `/study` | `1425px` body, `x=0`, Light & Dark OK | — | `375px` body, `x=0`, touch targets `44–56px` | Pass |
| `/courses/{uuid}` | `1425px` body, `x=0` | — | `375px` body, `x=0`, touch targets `44–56px` | Pass |
| `/study/certificates` | `1425px` body, `x=0` | — | `375px` body, `x=0`, touch targets `44–56px` | Pass |
| `/admin` | `1425px` body, `x=0`, Light & Dark OK | `753px` body, `x=0` | Fixed topbar trigger clipping (`hidden sm:inline` icon pills) | Fixed & Re-verified |
| `/admin/courses` | `1425px` body, `x=0` (table scrolls inside container) | — | `375px` body, `x=0` (table scrolls inside card) | Pass (cover MinIO note) |
| `/admin/sections` | `1440px` body, `x=0` (table scrolls inside container) | — | `375px` body, `x=0` (table scrolls inside card); double `<select>` arrow fixed | Fixed & Re-verified |

> Note: `1425px`, `753px`, and `375px` equal viewport width minus the `15px` desktop-style vertical scrollbar; no horizontal body scroll occurs.

## Breakpoint Design Rules

- **Desktop (`>= 1280px` / `xl`)**: Persistent sidebar, 3-column `AdminDashboard` grid, multi-column student dashboard and syllabus + rail layouts.
- **Tablet (`768px–1279px`)**: Collapsible sidebar, single-column `AdminDashboard` widget stacking enforced by `AdminDashboard::getColumns()` and `@media (max-width: 79.98rem)`.
- **Mobile (`< 640px` / `sm`)**: Dedicated `MobileNav` bottom bar (`56px` buttons), `44×44px` header actions, icon-only topbar triggers in Filament (`Bot Operations`, `Echo AI`), horizontal scroll scoped inside table containers (`.fi-ta-ctn`).
