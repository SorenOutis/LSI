<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { ArrowLeft, ArrowRight, CheckCircle2, Clock } from 'lucide-vue-next';
import { computed } from 'vue';
import SeoHead from '@/components/Seo/SeoHead.vue';
import WelcomeFooter from '@/components/welcome/WelcomeFooter.vue';
import WelcomeHeader from '@/components/welcome/WelcomeHeader.vue';
import type { BlogSummary } from '@/pages/Blog/Index.vue';

interface ArticleSection {
    heading: string;
    paragraphs: string[];
    bullets?: string[];
    code?: string;
    tip?: string;
}

interface ArticleFaq {
    question: string;
    answer: string;
}

interface BlogArticle extends BlogSummary {
    sections: ArticleSection[];
    takeaways: string[];
    faqs: ArticleFaq[];
}

const props = defineProps<{
    article: BlogArticle;
    related: BlogSummary[];
}>();

const formatDate = (raw: string): string => {
    const parsed = new Date(`${raw}T00:00:00`);
    if (Number.isNaN(parsed.getTime())) {
        return raw;
    }
    return new Intl.DateTimeFormat('en-US', {
        month: 'long',
        day: 'numeric',
        year: 'numeric',
    }).format(parsed);
};

const jsonLd = computed(() => [
    {
        '@context': 'https://schema.org',
        '@type': 'Article',
        headline: props.article.title,
        description: props.article.excerpt,
        author: { '@id': 'https://lsi.koamishin.com/#organization' },
        publisher: { '@id': 'https://lsi.koamishin.com/#organization' },
        mainEntityOfPage: `https://lsi.koamishin.com${props.article.url}`,
        datePublished: props.article.publishedAt,
        dateModified: props.article.updatedAt,
        image: 'https://lsi.koamishin.com/brand/og-cover.png',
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
            {
                '@type': 'ListItem',
                position: 3,
                name: props.article.title,
                item: `https://lsi.koamishin.com${props.article.url}`,
            },
        ],
    },
    ...(props.article.faqs.length > 0
        ? [
              {
                  '@context': 'https://schema.org',
                  '@type': 'FAQPage',
                  mainEntity: props.article.faqs.map((faq) => ({
                      '@type': 'Question',
                      name: faq.question,
                      acceptedAnswer: {
                          '@type': 'Answer',
                          text: faq.answer,
                      },
                  })),
              },
          ]
        : []),
]);
</script>

<template>
    <div
        class="min-h-screen overflow-x-clip bg-background font-sans text-foreground selection:bg-primary/20"
    >
        <Head :title="`${article.title} — LSI Guides`" />
        <SeoHead
            :title="`${article.title} — LSI Guides`"
            :description="article.excerpt"
            type="article"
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

        <main class="mx-auto max-w-[820px] px-6 py-12 lg:px-8 lg:py-16">
            <nav aria-label="Breadcrumb" class="text-xs text-muted-foreground">
                <Link href="/" class="hover:text-foreground">Home</Link>
                <span class="mx-2">/</span>
                <Link href="/blog" class="hover:text-foreground">Guides</Link>
                <span class="mx-2">/</span>
                <span class="text-foreground">{{ article.category }}</span>
            </nav>

            <header class="mt-8">
                <div class="flex flex-wrap items-center gap-3 text-xs">
                    <span
                        class="font-semibold tracking-[0.14em] text-brand uppercase"
                    >
                        {{ article.category }}
                    </span>
                    <span class="text-border">&middot;</span>
                    <span
                        class="inline-flex items-center gap-1 text-muted-foreground"
                    >
                        <Clock class="h-3.5 w-3.5" aria-hidden="true" />
                        {{ article.readTime }}
                    </span>
                    <span class="text-border">&middot;</span>
                    <span class="text-muted-foreground">
                        Updated {{ formatDate(article.updatedAt) }}
                    </span>
                </div>

                <h1
                    class="mt-4 font-sans text-3xl leading-[1.08] font-semibold tracking-[-0.035em] sm:text-5xl"
                >
                    {{ article.title }}
                </h1>
                <p
                    class="mt-5 text-base leading-relaxed text-muted-foreground sm:text-lg"
                >
                    {{ article.excerpt }}
                </p>
            </header>

            <article class="mt-10 space-y-10 border-t border-border/70 pt-10">
                <section
                    v-for="section in article.sections"
                    :key="section.heading"
                    class="space-y-4"
                >
                    <h2
                        class="font-sans text-2xl leading-snug font-semibold tracking-[-0.025em] text-foreground"
                    >
                        {{ section.heading }}
                    </h2>
                    <p
                        v-for="(paragraph, idx) in section.paragraphs"
                        :key="idx"
                        class="text-[15.5px] leading-[1.75] text-foreground/90"
                    >
                        {{ paragraph }}
                    </p>
                    <ul
                        v-if="section.bullets?.length"
                        class="space-y-2.5 pl-1 text-[15px] leading-relaxed text-foreground/90"
                    >
                        <li
                            v-for="bullet in section.bullets"
                            :key="bullet"
                            class="flex items-start gap-2.5"
                        >
                            <span
                                class="mt-2.5 h-1.5 w-1.5 shrink-0 rounded-full bg-brand"
                                aria-hidden="true"
                            />
                            <span>{{ bullet }}</span>
                        </li>
                    </ul>
                    <pre
                        v-if="section.code"
                        class="overflow-x-auto rounded-2xl border border-border/80 bg-muted/50 p-4 font-mono text-[13px] leading-relaxed text-foreground"
                    ><code>{{ section.code }}</code></pre>
                    <aside
                        v-if="section.tip"
                        class="rounded-2xl border border-brand/25 bg-brand/[0.06] px-5 py-4 text-sm leading-relaxed text-foreground"
                    >
                        <span class="font-semibold text-brand">Tip:</span>
                        {{ section.tip }}
                    </aside>
                </section>

                <!-- Key Takeaways -->
                <section
                    v-if="article.takeaways.length"
                    class="rounded-3xl border border-border/80 bg-card p-6 shadow-xs sm:p-7"
                >
                    <h2
                        class="text-xs font-semibold tracking-[0.14em] text-muted-foreground uppercase"
                    >
                        Key Takeaways
                    </h2>
                    <ul class="mt-4 space-y-2.5 text-sm leading-relaxed">
                        <li
                            v-for="item in article.takeaways"
                            :key="item"
                            class="flex items-start gap-2.5"
                        >
                            <CheckCircle2
                                class="mt-0.5 h-4 w-4 shrink-0 text-emerald-600 dark:text-emerald-400"
                                aria-hidden="true"
                            />
                            <span>{{ item }}</span>
                        </li>
                    </ul>
                </section>

                <!-- FAQs -->
                <section v-if="article.faqs.length" class="space-y-4">
                    <h2
                        class="font-sans text-2xl font-semibold tracking-[-0.025em] text-foreground"
                    >
                        Frequently Asked Questions
                    </h2>
                    <div
                        class="divide-y divide-border/70 border-y border-border/70"
                    >
                        <div
                            v-for="faq in article.faqs"
                            :key="faq.question"
                            class="py-5"
                        >
                            <h3 class="text-sm font-semibold text-foreground">
                                {{ faq.question }}
                            </h3>
                            <p
                                class="mt-2 text-sm leading-relaxed text-muted-foreground"
                            >
                                {{ faq.answer }}
                            </p>
                        </div>
                    </div>
                </section>
            </article>

            <!-- Related Guides -->
            <section
                v-if="related.length"
                class="mt-14 border-t border-border/70 pt-10"
            >
                <div class="flex items-center justify-between gap-4">
                    <h2
                        class="font-sans text-2xl font-semibold tracking-[-0.025em] text-foreground"
                    >
                        More Guides
                    </h2>
                    <Link
                        href="/blog"
                        class="inline-flex items-center gap-1 text-xs font-semibold text-brand hover:underline"
                    >
                        <ArrowLeft class="h-3.5 w-3.5" aria-hidden="true" />
                        All guides
                    </Link>
                </div>
                <div class="mt-6 grid gap-4 sm:grid-cols-3">
                    <Link
                        v-for="item in related"
                        :key="item.slug"
                        :href="item.url"
                        class="group flex flex-col justify-between gap-3 rounded-2xl border border-border/80 bg-card p-4 transition-all hover:border-foreground/30 hover:shadow-xs"
                    >
                        <div class="space-y-1.5">
                            <p
                                class="text-[11px] font-semibold text-muted-foreground"
                            >
                                {{ item.category }}
                            </p>
                            <h3
                                class="text-sm leading-snug font-semibold text-foreground transition-colors group-hover:text-brand"
                            >
                                {{ item.title }}
                            </h3>
                        </div>
                        <span
                            class="inline-flex items-center gap-1 text-xs font-semibold text-foreground group-hover:text-brand"
                        >
                            Read
                            <ArrowRight class="h-3 w-3" aria-hidden="true" />
                        </span>
                    </Link>
                </div>
            </section>
        </main>

        <WelcomeFooter :dashboard="() => '/dashboard'" />
    </div>
</template>
