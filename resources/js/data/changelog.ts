export interface ChangelogFeature {
    title: string;
    description: string;
    tag: 'New' | 'Improved' | 'Fix';
    icon?: string;
}

export interface ChangelogRelease {
    version: string;
    title: string;
    date: string;
    isCurrent?: boolean;
    summary: string;
    features: ChangelogFeature[];
}

export const CHANGELOG_RELEASES: ChangelogRelease[] = [
    {
        version: 'v6.4.1',
        title: 'Action-First Student Pages Revamp',
        date: 'December 2026',
        isCurrent: true,
        summary:
            'Every core student page now leads with what matters next, one clear action, and a calmer list below.',
        features: [
            {
                title: 'Assignments Due Next & Urgency Groups',
                description:
                    'See your next due task on top, browse Overdue, This week, Later, and Done groups, and filter from a single popover.',
                tag: 'Improved',
                icon: 'ClipboardList',
            },
            {
                title: 'Exams & Assignments Link Switcher',
                description:
                    'Jump cleanly between Activity Hub exams and Assignments while keeping your Continue where you left off card up front.',
                tag: 'Improved',
                icon: 'GraduationCap',
            },
            {
                title: 'Focused Grades, Library & Leaderboard',
                description:
                    'Grades lead with subjects needing attention and compact stats, Library cards keep just category, title, and actions, and Leaderboard shows how much XP you need for the next rank.',
                tag: 'Improved',
                icon: 'Sparkles',
            },
        ],
    },
    {
        version: 'v6.4.0',
        title: 'Obsidian Bento Redesign & Metallic LSI Pro Card',
        date: 'December 2026',
        isCurrent: false,
        summary:
            'A unified obsidian bento look across Dashboard, Grades, Calendar, Activity Hub, Study, Library, Leaderboard, Chats, and Billing.',
        features: [
            {
                title: 'Metallic LSI Pro Member Card',
                description:
                    'View your personalized LSI Learner and LSI Pro card with a subtle metallic sheen, section badge, member ID, and instant perks switcher.',
                tag: 'New',
                icon: 'CreditCard',
            },
            {
                title: 'Quick Actions & XP Activity Ledger',
                description:
                    'Jump straight to Daily Goal, Streak Map, Activity, Calendar, or Daily XP from the hero card, and filter your recent XP history by Claims or Earned.',
                tag: 'New',
                icon: 'LayoutGrid',
            },
            {
                title: 'Unified Student Pages',
                description:
                    'Consistent obsidian surfaces, hairline borders, and balanced tablet and desktop grids across every core student page.',
                tag: 'Improved',
                icon: 'Sparkles',
            },
        ],
    },
    {
        version: 'v6.3.0',
        title: 'LSIv2 Refresh: Guided Onboarding & Minimalist Workspace',
        date: 'December 2026',
        isCurrent: false,
        summary:
            'A calmer, cleaner LSIv2 interface across every student page, guided class and study onboarding, and verified certificates on your profile.',
        features: [
            {
                title: 'Guided LSIv2 Onboarding & Interactive Tour',
                description:
                    'Pick your daily study pace, enter your class section code or continue in self-study mode inside Soren’s chat, and take a tailored split-screen feature tour.',
                tag: 'New',
                icon: 'MessageCircle',
            },
            {
                title: 'Minimalist Student Workspace',
                description:
                    'Cleaner, quieter layouts across Dashboard, Activity Hub, Calendar, Library, Study, Grades, Chats, and Shop with better desktop alignment.',
                tag: 'Improved',
                icon: 'LayoutGrid',
            },
            {
                title: 'Full-Canvas Profile & Trophy Case',
                description:
                    'Full-width desktop profile banner, side-by-side Level XP and Trophy Case for verified course certificates, and paginated activity history.',
                tag: 'Improved',
                icon: 'Award',
            },
            {
                title: 'Smarter Activity Hub & Exam Overview',
                description:
                    'Action-first exam sorting, quick status filters, adaptive part cards, and clearer open, upcoming, and closed exam callouts.',
                tag: 'Improved',
                icon: 'GraduationCap',
            },
            {
                title: 'Streamlined Sign-In, Registration & Logout',
                description:
                    'Cleaner auth cards, a simpler 2-step sign-up flow with floating-label inputs, and a focused sign-out confirmation.',
                tag: 'Improved',
                icon: 'ShieldCheck',
            },
        ],
    },
    {
        version: 'v6.2.0',
        title: 'Voice Study Companion & Merch Bento',
        date: 'October 2026',
        summary:
            'Interactive speech recognition for Echo AI, official student merchandise bento showcase, and responsive mobile bottom sheets.',
        features: [
            {
                title: 'Hands-Free Voice Dictation',
                description:
                    'Talk directly to your AI study companion using fast browser speech recognition without typing.',
                tag: 'New',
                icon: 'Mic',
            },
            {
                title: 'Official Merchandise Showcase',
                description:
                    'Browse official apparel and campus gear with interactive colorway previews, edition switchers, and quick-view modals.',
                tag: 'New',
                icon: 'ShoppingBag',
            },
            {
                title: 'Fast Mobile Bottom Sheets & Navigation',
                description:
                    'Smoother sheet transitions, responsive touch drawers, and instant tab bar switches designed for mobile screens.',
                tag: 'Improved',
                icon: 'Zap',
            },
            {
                title: 'Interactive Notification Hub',
                description:
                    'Instant alerts for coursework milestones, XP gains, and level-ups delivered right to your top bar.',
                tag: 'Improved',
                icon: 'Sparkles',
            },
        ],
    },
    {
        version: 'v6.1.0',
        title: 'Activity Hub, Streaks & Soundtrack',
        date: 'September 2026',
        summary:
            'Consolidated activities workspace with streak freeze protections, submission tracking, and ambient study music.',
        features: [
            {
                title: 'Unified Activity Hub',
                description:
                    'View assignments, prelims, midterms, and finals in a unified gradebook stream with real-time submission tracking.',
                tag: 'New',
                icon: 'GraduationCap',
            },
            {
                title: 'Streak Protection & Rewards',
                description:
                    'Protect your daily study streak with streak freezes and earn bonus XP multipliers for regular participation.',
                tag: 'Improved',
                icon: 'Flame',
            },
            {
                title: 'Focus Audio Soundtrack',
                description:
                    'Listen to curated lo-fi and ambient study tracks directly inside the student workspace.',
                tag: 'New',
                icon: 'Music',
            },
        ],
    },
    {
        version: 'v6.0.0',
        title: 'LSI Student Platform Launch',
        date: 'August 2026',
        summary:
            'The Learning Systems Intelligence (LSI) student experience with interactive gamification, faster lessons, and modern mobile views.',
        features: [
            {
                title: 'Interactive Gamification & Leaderboards',
                description:
                    'Level up your student profile, collect achievement badges, and climb section rankings with each completed lesson.',
                tag: 'New',
                icon: 'Award',
            },
            {
                title: 'Lightning-Fast Course Navigation',
                description:
                    'Browse courses, lesson modules, and interactive quizzes with zero reload latency on any device.',
                tag: 'New',
                icon: 'Rocket',
            },
        ],
    },
];
