<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { ArrowRight } from 'lucide-vue-next';
import { computed } from 'vue';
import SeoHead from '@/components/Seo/SeoHead.vue';
import WelcomeFooter from '@/components/welcome/WelcomeFooter.vue';
import WelcomeHeader from '@/components/welcome/WelcomeHeader.vue';
import { dashboard, login, register } from '@/routes';

const props = withDefaults(
    defineProps<{
        canRegister: boolean;
    }>(),
    {
        canRegister: true,
    },
);

const sections = [
    {
        id: 'account',
        title: '1. Account responsibility',
        body: 'You are responsible for maintaining the confidentiality of your account credentials and for activity under your account. If you believe your account was accessed without permission, change your password and contact your school or our support team at once.',
    },
    {
        id: 'acceptable-use',
        title: '2. Acceptable use',
        body: 'You agree not to abuse, disrupt, scrape, reverse engineer, or attempt unauthorized access to platform services, data, or accounts. Automated collection of other users data is not allowed.',
    },
    {
        id: 'content',
        title: '3. Content, conduct, and copyright',
        body: 'You retain ownership of content you submit, such as answers, messages, and support tickets. You grant LSI permission to process and display that content to provide core features such as grading, feedback, leaderboards, and support. Harassment, bullying, threats, hate speech, and abusive content are strictly prohibited across the platform, including the Community Lounge and anonymous shoutouts. Posts that break these rules may be reviewed and removed without notice. Educators represent that they own or have permission to upload any teaching materials, documents, or questions they share on LSI. If you believe content infringes your copyright under the Philippine Intellectual Property Code (RA 8293), email hello@koamishin.dev with the link and proof of ownership so we can review and take it down promptly.',
    },
    {
        id: 'learning-features',
        title: '4. Learning features, Echo AI, and certificates',
        body: 'AI features only draft content. Generated questions, essay grades, and feedback suggestions land in a teacher review queue and must be explicitly approved or rejected by a teacher. No AI write happens on its own. Teacher decisions on grades and feedback are final inside the platform. Echo AI and other AI outputs may contain mistakes or inaccuracies, so teachers and learners must verify important information independently. LSI certificates verify completion of a course on LSI and are not government-accredited academic degrees, DepEd or CHED diplomas, or professional licenses.',
    },
    {
        id: 'payments-and-refunds',
        title: '5. Payments, billing, and refund policy',
        body: 'Paid features include one-time LSI Pro course access unlocks, verified certificate release fees, and school workspace seat plans processed through Polar (our Merchant of Record) or other supported payment providers. One-time digital unlocks and issued certificates are delivered immediately and are generally non-refundable once accessed or released. However, if you experience a duplicate charge, unauthorized transaction, or verified technical billing error, email hello@koamishin.dev within 14 days of payment for a full review and refund. School workspace seat plans are billed per educator seat (each seat includes up to 35 students) and do not auto-renew without owner action. You may stop future renewals at any time before paying the next cycle. Downloadable confirmations are digital payment receipts and summaries.',
    },
    {
        id: 'trial-and-retention',
        title: '6. Trial expiration, workspace locking, and data retention',
        body: 'Free school workspace trials run for 14 days (up to 35 students per seat). Reminder emails are sent before the trial ends and when it expires. Active in-progress exams are never interrupted by a trial lock. If a workspace is locked after the trial or a paid plan expires, workspace owners can still sign in to pay and reactivate or export their gradebook and data. Locked workspace data is retained for 30 days after locking. If the workspace is not reactivated within 30 days, all workspace data is permanently deleted within 7 days after the retention window (37 days total from lock) and cannot be recovered.',
    },
    {
        id: 'schools-and-minors',
        title: '7. Schools, minors, and parental consent',
        body: 'For school workspaces onboarding learners under 18 years old, the school acts as the Personal Information Controller (PIC) and is responsible for obtaining required parent or guardian consent under the Philippine Data Privacy Act of 2012 (RA 10173). LSI acts as the Personal Information Processor (PIP) following the school instructions. Learners under 18 who create an account outside a school workspace must have permission from a parent or legal guardian.',
    },
    {
        id: 'availability',
        title: '8. Availability',
        body: 'We may update, suspend, or discontinue parts of the service without notice, and uninterrupted uptime is not guaranteed. Scheduled maintenance windows may temporarily limit access.',
    },
    {
        id: 'liability',
        title: '9. Limitation of liability',
        body: 'The platform is provided on an as is basis and is not liable for indirect, incidental, or consequential damages. Nothing in these terms limits liability where the law does not allow it.',
    },
    {
        id: 'privacy',
        title: '10. Privacy',
        body: 'How we collect, use, share, and delete your data is described in the Privacy Policy, which forms part of these terms. By using LSI you also accept the Privacy Policy and the Cookie Policy.',
    },
    {
        id: 'governing-law',
        title: '11. Governing law and disputes',
        body: 'These terms are governed by the laws of the Republic of the Philippines, including the Data Privacy Act of 2012 (RA 10173), Internet Transactions Act (RA 11967), Consumer Act (RA 7394), and Intellectual Property Code (RA 8293). If a dispute arises, please contact hello@koamishin.dev first so we can work toward a good-faith resolution before formal legal proceedings.',
    },
    {
        id: 'changes',
        title: '12. Changes to these terms',
        body: 'These terms may be revised from time to time. Continued use after updates means you accept the revised terms. The effective date is shown on this page.',
    },
];

const seoJsonLd = computed(() => [
    {
        '@context': 'https://schema.org',
        '@type': 'BreadcrumbList',
        itemListElement: [
            {
                '@type': 'ListItem',
                position: 1,
                name: 'Home',
                item:
                    typeof window !== 'undefined'
                        ? `${window.location.origin}/`
                        : 'https://lsi.koamishin.com/',
            },
            {
                '@type': 'ListItem',
                position: 2,
                name: 'Terms and Conditions',
                item:
                    typeof window !== 'undefined'
                        ? `${window.location.origin}/terms`
                        : 'https://lsi.koamishin.com/terms',
            },
        ],
    },
]);
</script>

<template>
    <Head title="Terms and Conditions | LSI - KOAMISHIN" />
    <SeoHead
        title="Terms and Conditions | LSI - KOAMISHIN"
        description="The rules for using LSI accounts, content, learning features, and support."
        type="article"
        :jsonld="seoJsonLd"
    />

    <div
        class="min-h-screen overflow-x-clip bg-[#f8f7f2] font-sans text-[#17201f] selection:bg-primary/20 dark:bg-background dark:text-foreground"
    >
        <WelcomeHeader
            :can-register="props.canRegister"
            :auth="$page.props.auth"
            :dashboard="() => dashboard().url"
            :login="() => login().url"
            :register="() => register().url"
            :branding="$page.props.schoolBranding"
            :is-booted="true"
            hide-scroll-nav
        />

        <main
            class="mx-auto flex max-w-3xl flex-col px-4 pt-8 pb-16 sm:px-6 sm:pt-12 sm:pb-24"
        >
            <p
                class="text-xs font-medium tracking-[0.16em] text-primary uppercase"
            >
                Legal
            </p>
            <h1
                class="mt-4 font-sans text-4xl leading-[1.05] font-semibold tracking-[-0.035em] text-foreground sm:text-5xl"
            >
                Terms and Conditions
            </h1>
            <p class="mt-4 text-sm text-muted-foreground">
                Effective date: December 27, 2026.
            </p>
            <p
                class="mt-6 text-sm leading-relaxed text-muted-foreground sm:text-base"
            >
                LSI is operated by Ortiz P. Bugtong Jr. (KOAMISHIN),
                Philippines. These terms govern your use of LSI. By creating an
                account or signing in with Google or GitHub, you accept these
                terms, the Privacy Policy, and the Cookie Policy.
            </p>

            <div
                class="mt-10 divide-y divide-border/70 border-y border-border/70"
            >
                <section
                    v-for="section in sections"
                    :key="section.id"
                    :id="section.id"
                    class="scroll-mt-32 py-7"
                    :aria-labelledby="`${section.id}-heading`"
                >
                    <h2
                        :id="`${section.id}-heading`"
                        class="text-base font-semibold text-foreground"
                    >
                        {{ section.title }}
                    </h2>
                    <p
                        class="mt-3 max-w-2xl text-sm leading-relaxed text-muted-foreground"
                    >
                        {{ section.body }}
                    </p>
                    <p
                        v-if="section.id === 'privacy'"
                        class="mt-3 flex flex-wrap gap-x-4 gap-y-2 text-sm"
                    >
                        <Link
                            href="/privacy"
                            class="font-medium text-primary underline decoration-primary/50 underline-offset-4 hover:text-foreground"
                        >
                            Read the Privacy Policy
                        </Link>
                        <Link
                            href="/cookies"
                            class="font-medium text-primary underline decoration-primary/50 underline-offset-4 hover:text-foreground"
                        >
                            Read the Cookie Policy
                        </Link>
                    </p>
                </section>
            </div>

            <section
                class="mt-12 rounded-2xl bg-[#17201f] px-6 py-8 text-[#f8f7f2] sm:px-10"
                aria-labelledby="terms-contact-heading"
            >
                <h2
                    id="terms-contact-heading"
                    class="font-sans text-2xl font-semibold tracking-[-0.03em]"
                >
                    Questions about these terms?
                </h2>
                <p class="mt-3 text-sm text-[#f8f7f2]/70">
                    Contact us and we will help.
                </p>
                <div class="mt-6 flex flex-col gap-3 sm:flex-row">
                    <Link
                        v-if="$page.props.auth?.user"
                        :href="dashboard().url"
                        class="inline-flex min-h-11 items-center justify-center gap-2 rounded-lg bg-[#b8e3d8] px-5 text-sm font-semibold text-[#17201f] transition-colors hover:bg-[#d3f0e7]"
                    >
                        Open dashboard
                        <ArrowRight class="h-4 w-4" aria-hidden="true" />
                    </Link>
                    <a
                        href="mailto:hello@koamishin.dev?subject=LSI%20terms%20question"
                        class="inline-flex min-h-11 items-center justify-center rounded-lg border border-[#f8f7f2]/45 px-5 text-sm font-medium text-[#f8f7f2] transition-colors hover:border-[#f8f7f2] hover:bg-[#f8f7f2]/10"
                    >
                        hello@koamishin.dev
                    </a>
                </div>
            </section>
        </main>

        <WelcomeFooter />
    </div>
</template>
