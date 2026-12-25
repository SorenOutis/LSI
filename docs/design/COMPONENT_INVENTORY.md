# LSI Component Inventory

Inventory of reusable UI primitives and domain components under `resources/js/components/`.

## 1. Core UI Primitives (`resources/js/components/ui/*`)

Built on headless accessible primitives styled with semantic tokens from `resources/css/app.css`.

| Directory | Components | Notes |
|---|---|---|
| `alert` | `Alert`, `AlertTitle`, `AlertDescription` | Status callouts (info, warning, destructive) |
| `avatar` | `Avatar`, `AvatarImage`, `AvatarFallback` | Student/admin initials and uploaded avatars |
| `badge` | `Badge` | Compact status, role, and counter pills |
| `breadcrumb` | `Breadcrumb`, `BreadcrumbList`, `BreadcrumbItem`, `BreadcrumbLink`, `BreadcrumbPage`, `BreadcrumbSeparator`, `BreadcrumbEllipsis` | Consistent page hierarchy trail |
| `button` | `Button` | Primary, secondary, outline, ghost, destructive, icon variants |
| `card` | `Card`, `CardHeader`, `CardTitle`, `CardDescription`, `CardAction`, `CardContent`, `CardFooter` | Standard surface container; avoid deep card nesting |
| `checkbox` | `Checkbox` | Accessible form checkbox |
| `collapsible` | `Collapsible`, `CollapsibleTrigger`, `CollapsibleContent` | Expand/collapse sections |
| `dialog` | `Dialog`, `DialogTrigger`, `DialogContent`, `DialogScrollContent`, `DialogHeader`, `DialogTitle`, `DialogDescription`, `DialogFooter`, `DialogClose`, `DialogOverlay` | Modal overlays with keyboard dismissal and focus trap |
| `dropdown-menu` | `DropdownMenu` + Trigger/Content/Item/CheckboxItem/RadioGroup/RadioItem/Label/Separator/Sub/Shortcut | Contextual action menus and user menu |
| `input` | `Input`, `AnimatedInput` | Standard text inputs and animated public auth inputs |
| `input-otp` | `InputOTP`, `InputOTPGroup`, `InputOTPSlot`, `InputOTPSeparator` | 2FA/OTP verification code entry |
| `label` | `Label` | Form field labels tied via `for`/`id` |
| `navigation-menu` | `NavigationMenu` + List/Item/Trigger/Content/Link/Indicator/Viewport | Public/desktop navigation |
| `progress` | `Progress` | Accessible progress bar |
| `select` | `Select` + Trigger/Value/Content/Group/Item/ItemText/Label/Separator/ScrollUpButton/ScrollDownButton | Accessible custom select |
| `separator` | `Separator` | Subtle hairline dividers |
| `sheet` | `Sheet` + Trigger/Content/Header/Title/Description/Footer/Close/Overlay | Slide-over drawers and mobile menus |
| `sidebar` | `Sidebar`, `SidebarProvider`, `SidebarInset`, `SidebarHeader`, `SidebarContent`, `SidebarFooter`, `SidebarGroup*`, `SidebarMenu*`, `SidebarRail`, `SidebarTrigger`, `SidebarInput`, `SidebarSeparator` | Primary application shell navigation |
| `skeleton` | `Skeleton` | Loading placeholders (shimmer/pulse) |
| `spinner` | `Spinner` | Inline pending/loading indicator |
| `spotlight-card` | `SpotlightCard` | Interactive featured card |
| `textarea` | `Textarea` | Multi-line form input |
| `tooltip` | `TooltipProvider`, `Tooltip`, `TooltipTrigger`, `TooltipContent` | Helpful hover/focus hints |

## 2. Shared Application Shell & Feedback Components

- **Shell & Navigation**: `AppShell.vue`, `AppContent.vue`, `AppHeader.vue`, `AppSidebar.vue`, `AppSidebarHeader.vue`, `NavMain.vue`, `NavFooter.vue`, `NavUser.vue`, `Breadcrumbs.vue`, `MobileNav.vue`, `MobileBottomSheet.vue`, `mobile/MobilePageHeader.vue`, `UserInfo.vue`, `UserMenuContent.vue`, `AppLogo.vue`, `AppLogoIcon.vue`, `PublicBrandMark.vue`.
- **Feedback, States & Modals**: `ResponsiveModal.vue`, `LogoutConfirmationModal.vue`, `GlobalLoader.vue`, `PageSkeleton.vue`, `common/CurtainWipeOverlay.vue`, `AlertError.vue`, `InputError.vue`, `MascotEmptyState.vue`, `PlaceholderPattern.vue`, `CookieConsentBanner.vue`, `WhatsNewModal.vue`, `AppearanceTabs.vue`.
- **Account & Auth**: `DeleteUser.vue`, `AvatarPickerModal.vue`, `CoverPhotoCropper.vue`, `SocialAuthButtons.vue`, `TwoFactorSetupModal.vue`, `TwoFactorRecoveryCodes.vue`, `HeaderSoundtrackPlayer.vue`, `Heading.vue`, `TextLink.vue`, `Seo/SeoHead.vue`.
- **AI & Companions**: `AiActionApprovalCard.vue`, `ChatAiOrb.vue`, `ChatNavigation.vue`, `ChatThinkingIndicator.vue`, `ChatThoughtTrace.vue`, `FoxCompanion.vue`, `FloatingWidget.vue`.
- **Onboarding & Section Join**: `OnboardingTour.vue`, `SectionSelectionModal.vue`, `onboarding/CreatorWelcomeChat.vue`, `onboarding/CreatorTourPreviewStage.vue`, `onboarding/StudentV2WelcomeModal.vue`.

## 3. Domain Component Groups

- **Dashboard (`components/dashboard/*`)**: `DashboardHero`, `DashboardSkeleton`, `MobileDashboard`, `CommandBar`, `TodayPanel`, `TodayStrip`, `ProgressCard`, `LevelProgressCard`, `SeasonProgressBand`, `ResumeLearningCard`, `StudyTodayCard`, `DailyRewardCard`, `ClaimXpButton`, `StreakCard`, `StreakCalendarModal`, `EmptyState`.
- **Courses & Lessons (`components/courses/*`, `components/lesson/*`)**: `CoursePaywallModal` (native `<dialog>` with demo checkout + join-by-code tabs), `LessonCourseSidebar`, `LessonDeckReviewModal`, `LessonHeroVisual`, `LessonIntroModal`, `LessonOutline`, `LessonProse`, `LessonReadingProgress`, `LessonTopicStepper`.
- **Study & Credentials (`components/study/*`)**: `CertificatePreview` (native `<dialog>` zero-scroll server-rendered preview), `DailyStudyReminderModal`, `HoldToConfirmButton`, `PathHero`, `PathRail`, `PathSteps`, `StudySetupFlow`, `StudyXpSummaryModal`.
- **Data Visualization & Rankings**: `GradeDistributionChart.vue`, `StreakHeatmap.vue`, `ImprovedLeaderboard.vue`.
- **Calendar, Community & Shop**: `calendar/CalendarEventCard.vue`, `community/CommunityAppBadge.vue`, `community/CommunityInstallPrompt.vue`, `shop/ShopQuickViewModal.vue`.
- **Marketing / Welcome (`components/welcome/*`)**: `WelcomeHeader`, `WelcomeHero`, `WelcomeStatement`, `WelcomeManifesto`, `WelcomeFooter`, `HeroDemoWindow`, `MiniDemo`, `AssessmentArtifact`, `QuizDraftPreview`, `CapabilitiesBento`, `FeatureCards`, `EchoPromptCta`, `PricingSection`, `RolePillSwitcher`, `SafetyBand`, `SectionRail`, `StatsBand`, `TechStackCarousel`, `TestimonialMarquee`, `UpdatesList`, `RevealGroup`.
- **Seasonal Overlays (`components/seasonal/*`)**: `ChristmasGarland.vue`, `SnowfallOverlay.vue`.

## 4. Consolidation Opportunities Identified

- Both `ui/dialog/*` (Radix Vue) and native `<dialog>` (`CertificatePreview.vue`, `CoursePaywallModal.vue`, `Certificates.vue`) are used. Native `<dialog>` provides rock-solid top-layer stacking and zero-scroll print/backdrop handling for media previews and paywalls; keep Radix `Dialog` for standard form/confirmation modals.
- `ResponsiveModal.vue` wraps modal/sheet behavior across viewports and should be preferred over ad-hoc custom overlays on mobile-heavy flows.
- Avoid adding new arbitrary hex colors (e.g., `#D97757`, `#7a756e`); use semantic Tailwind token classes (`bg-brand`, `text-brand-strong`, `text-muted-foreground`, `bg-card`, `border-border`).
