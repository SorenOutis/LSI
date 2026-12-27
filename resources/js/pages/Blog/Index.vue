<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { ArrowRight, BookOpen, Clock } from 'lucide-vue-next';
import { computed, ref } from 'vue';
import SeoHead from '@/components/Seo/SeoHead.vue';
import WelcomeFooter from '@/components/welcome/WelcomeFooter.vue';
import WelcomeHeader from '@/components/welcome/WelcomeHeader.vue';

export interface BlogSummary {
    slug: string;
    title: string;
    excerpt: string;
    category: string;
    readTime: string;
    publishedAt: string;
    updatedAt: string;
    isPillar: boolean;
    url: string;
}

const props = defineProps<{
    articles: BlogSummary[];
    categories: string[];
}>();

const activeCategory = ref<string>('All');

const filterOptions = computed(() => ['All', ...props.categories]);

const pillarArticle = computed(
    () => props.articles.find((article) => article.isPillar) ?? null,
);

const filteredArticles = computed(() => {
    const items = props.articles.filter((article) => !article.isPillar);
    if (activeCategory.value === 'All') {
        return items;
    }
    return items.filter((article) => article.category === activeCategory.value);
});

const formatDate = (raw: string): string => {
    const parsed = new Date(`${raw}T00:00:00`);
    if (Number.isNaN(parsed.getTime())) {
        return raw;
    }
    return new Intl.DateTimeFormat('en-US', {
        month: 'short',
        day: 'numeric',
        year: 'numeric',
    }).format(parsed);
};

const jsonLd = computed(() => [
    {
        '@context': 'https://schema.org',
        '@type': 'CollectionPage',
        name: 'LSI Guides — Teaching, Study Science & IT/CS Study Guides',
        description:
            'Original, practical guides on formative assessment, spaced repetition, human-in-the-loop AI grading, SQL, Git, networking, and Python for educators and students.',
        url: 'https://lsi.koamishin.com/blog',
        publisher: { '@id': 'https://lsi.koamishin.com/#organization' },
    },
    {
        '@context': 'https://schema.org',
        '@type': 'BreadcrumbList',
        itemListElement: [
            {
                '@type': 'ListItem',
                position: 1,
                name: 'Home',
                item: 'https://lsi.koamishin.com/',
            },
            {
                '@type': 'ListItem',
                position: 2,
                name: 'Guides',
                item: 'https://lsi.koamishin.com/blog',
            },
        ],
    },
]);
</script>

<template>
    <div
        class="min-h-screen overflow-x-clip bg-background font-sans text-foreground selection:bg-primary/20"
    >
        <Head title="Guides — Teaching, Study Science & IT/CS" />
        <SeoHead
            title="Guides — Teaching, Study Science & IT/CS"
            description="Free, original guides on formative assessment, spaced repetition, human-in-the-loop AI grading, SQL, Git, computer networking, and Python."
            :jsonld="jsonLd"
        />

        <WelcomeHeader
            :can-register="true"
            :auth="$page.props.auth"
            :dashboard="() => '/dashboard'"
            :login="() => '/login'"
            :register="() => '/register'"
            :branding="$page.props.schoolBranding"
            :is-booted="true"
        />

        <main class="mx-auto max-w-6xl px-6 py-12 lg:px-8 lg:py-16">
            <nav aria-label="Breadcrumb" class="text-xs text-muted-foreground">
                <Link href="/" class="hover:text-foreground">Home</Link>
                <span class="mx-2">/</span>
                <span class="text-foreground">Guides</span>
            </nav>

            <header class="mt-8 max-w-3xl">
                <p
                    class="inline-flex items-center gap-2 text-xs font-semibold tracking-[0.16em] text-brand uppercase"
                >
                    <BookOpen class="h-3.5 w-3.5" aria-hidden="true" />
                    LSI Library &amp; Journal
                </p>
                <h1
                    class="mt-3 font-sans text-4xl leading-[1.06] font-semibold tracking-[-0.035em] sm:text-5xl"
                >
                    Practical guides for better teaching and deeper learning.
                </h1>
                <p
                    class="mt-4 text-base leading-relaxed text-muted-foreground sm:text-lg"
                >
                    Classroom-tested playbooks on assessment, memory science,
                    responsible AI grading, and core computer science topics —
                    free to read with no account required.
                </p>
            </header>

            <!-- Featured Pillar Guide -->
            <Link
                v-if="
                    pillarArticle &&
                    (activeCategory === 'All' ||
                        activeCategory === pillarArticle.category)
                "
                :href="pillarArticle.url"
                data-testid="blog-pillar-card"
                class="group mt-10 flex flex-col justify-between gap-6 rounded-3xl border border-border/80 bg-card p-6 shadow-xs transition-all hover:border-foreground/30 hover:shadow-md sm:p-8 lg:flex-row lg:items-center"
            >
                <div class="max-w-2xl space-y-3">
                    <div class="flex flex-wrap items-center gap-2.5">
                        <span
                            class="rounded-full bg-brand/12 px-2.5 py-0.5 text-[11px] font-semibold tracking-wide text-brand uppercase"
                        >
                            Pillar Guide
                        </span>
                        <span class="text-xs font-medium text-muted-foreground">
                            {{ pillarArticle.category }}
                        </span>
                        <span
                            class="inline-flex items-center gap-1 text-xs text-muted-foreground"
                        >
                            <Clock class="h-3 w-3" aria-hidden="true" />
                            {{ pillarArticle.readTime }}
                        </span>
                    </div>
                    <h2
                        class="font-sans text-2xl leading-tight font-semibold tracking-[-0.03em] text-foreground transition-colors group-hover:text-brand sm:text-3xl"
                    >
                        {{ pillarArticle.title }}
                    </h2>
                    <p
                        class="text-sm leading-relaxed text-muted-foreground sm:text-[15px]"
                    >
                        {{ pillarArticle.excerpt }}
                    </p>
                </div>
                <span
                    class="inline-flex min-h-11 shrink-0 items-center justify-center gap-2 rounded-full bg-foreground px-5 text-xs font-semibold text-background transition-opacity group-hover:opacity-90"
                >
                    Read pillar guide
                    <ArrowRight class="h-3.5 w-3.5" aria-hidden="true" />
                </span>
            </Link>

            <!-- Category filter bar -->
            <div
                class="mt-10 flex flex-wrap items-center gap-2"
                role="tablist"
                aria-label="Filter guides by category"
            >
                <button
                    v-for="cat in filterOptions"
                    :key="cat"
                    type="button"
                    role="tab"
                    :aria-selected="activeCategory === cat"
                    class="min-h-10 cursor-pointer rounded-full border px-4 text-xs font-semibold transition-colors"
                    :class="
                        activeCategory === cat
                            ? 'border-foreground bg-foreground text-background'
                            : 'border-border/80 bg-card text-muted-foreground hover:border-foreground/30 hover:text-foreground'
                    "
                    @click="activeCategory = cat"
                >
                    {{ cat }}
                </button>
            </div>

            <!-- Guides grid -->
            <div class="mt-8 grid gap-5 md:grid-cols-2">
                <Link
                    v-for="article in filteredArticles"
                    :key="article.slug"
                    :href="article.url"
                    class="group flex flex-col justify-between gap-4 rounded-3xl border border-border/80 bg-card p-6 shadow-xs transition-all hover:border-foreground/30 hover:shadow-md"
                >
                    <div class="space-y-3">
                        <div class="flex flex-wrap items-center gap-2.5">
                            <span
                                class="rounded-full bg-muted px-2.5 py-0.5 text-[11px] font-semibold text-foreground"
                            >
                                {{ article.category }}
                            </span>
                            <span
                                class="inline-flex items-center gap-1 text-xs text-muted-foreground"
                            >
                                <Clock class="h-3 w-3" aria-hidden="true" />
                                {{ article.readTime }}
                            </span>
                        </div>
                        <h3
                            class="font-sans text-xl leading-snug font-semibold tracking-[-0.025em] text-foreground transition-colors group-hover:text-brand sm:text-2xl"
                        >
                            {{ article.title }}
                        </h3>
                        <p
                            class="text-sm leading-relaxed text-muted-foreground"
                        >
                            {{ article.excerpt }}
                        </p>
                    </div>
                    <div
                        class="flex items-center justify-between border-t border-border/60 pt-4 text-xs"
                    >
                        <span class="text-muted-foreground">
                            {{ formatDate(article.publishedAt) }}
                        </span>
                        <span
                            class="inline-flex items-center gap-1 font-semibold text-foreground transition-colors group-hover:text-brand"
                        >
                            Read guide
                            <ArrowRight
                                class="h-3.5 w-3.5"
                                aria-hidden="true"
                            />
                        </span>
                    </div>
                </Link>
            </div>
        </main>

        <WelcomeFooter :dashboard="() => '/dashboard'" />
    </div>
</template>
