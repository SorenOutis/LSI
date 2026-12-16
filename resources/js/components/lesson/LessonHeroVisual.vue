<script setup lang="ts">
import { computed } from 'vue';

const props = withDefaults(
    defineProps<{
        courseName?: string;
        lessonTitle?: string;
        lessonNumber?: number;
        totalLessons?: number;
        completed?: boolean;
    }>(),
    {
        courseName: '',
        lessonTitle: '',
        lessonNumber: 0,
        totalLessons: 0,
        completed: false,
    },
);

type SceneType = 'web' | 'sql' | 'git' | 'network' | 'security' | 'algo';

const scene = computed<SceneType>(() => {
    const hay = `${props.courseName} ${props.lessonTitle}`.toLowerCase();

    if (
        /(html|css|dom|web|browser|frontend|javascript|accessibility|form|http)/.test(
            hay,
        )
    ) {
        return 'web';
    }
    if (/(sql|database|relational|schema|query|normaliz|index)/.test(hay)) {
        return 'sql';
    }
    if (/(git|github|branch|commit|devops|ci\/cd|pipeline|deploy)/.test(hay)) {
        return 'git';
    }
    if (
        /(network|tcp|ip|linux|cloud|docker|kubernetes|container|server|os|system)/.test(
            hay,
        )
    ) {
        return 'network';
    }
    if (
        /(cyber|security|crypto|auth|privacy|support|service|incident)/.test(
            hay,
        )
    ) {
        return 'security';
    }

    return 'algo';
});

const sceneLabel = computed<string>(() => {
    switch (scene.value) {
        case 'web':
            return 'DOM · LAYOUT';
        case 'sql':
            return 'TABLES · KEYS';
        case 'git':
            return 'BRANCH · FLOW';
        case 'network':
            return 'STACK · PACKETS';
        case 'security':
            return 'SHIELD · VERIFY';
        default:
            return 'NODES · SIGNAL';
    }
});

const stepBadge = computed<string>(() => {
    if (props.lessonNumber > 0 && props.totalLessons > 0) {
        return `${String(props.lessonNumber).padStart(2, '0')} / ${String(props.totalLessons).padStart(2, '0')}`;
    }
    return '';
});
</script>

<template>
    <div
        data-testid="lesson-hero-visual"
        :data-scene="scene"
        class="lesson-hero-visual relative flex h-full min-h-[11.5rem] w-full flex-col justify-between overflow-hidden p-4 select-none sm:min-h-[13rem] sm:p-5"
        aria-hidden="true"
    >
        <!-- Subtle architectural dot grid -->
        <div class="lhv-grid pointer-events-none absolute inset-0" />

        <!-- Top micro-bar -->
        <div
            class="relative z-10 flex items-center justify-between gap-2 font-mono text-[10px] font-semibold tracking-[0.14em] text-muted-foreground/80"
        >
            <span class="inline-flex items-center gap-1.5">
                <span
                    class="lhv-live-dot h-1.5 w-1.5 rounded-full"
                    :class="completed ? 'bg-emerald-500' : 'bg-brand'"
                />
                {{ sceneLabel }}
            </span>
            <span v-if="stepBadge" class="tabular-nums opacity-80">
                {{ stepBadge }}
            </span>
        </div>

        <!-- Center animated vector scene -->
        <div
            class="relative z-10 my-auto flex items-center justify-center py-2"
        >
            <!-- 1. WEB / DOM WIREFRAME -->
            <svg
                v-if="scene === 'web'"
                viewBox="0 0 280 132"
                class="h-28 w-full max-w-[280px] overflow-visible sm:h-32"
                fill="none"
            >
                <!-- Browser frame -->
                <rect
                    x="14"
                    y="8"
                    width="252"
                    height="116"
                    rx="12"
                    class="fill-card stroke-border"
                    stroke-width="1.25"
                />
                <!-- Window dots -->
                <circle
                    cx="30"
                    cy="22"
                    r="2.8"
                    class="fill-muted-foreground/35"
                />
                <circle
                    cx="40"
                    cy="22"
                    r="2.8"
                    class="fill-muted-foreground/35"
                />
                <circle
                    cx="50"
                    cy="22"
                    r="2.8"
                    class="fill-muted-foreground/35"
                />
                <line
                    x1="14"
                    y1="34"
                    x2="266"
                    y2="34"
                    class="stroke-border"
                    stroke-width="1"
                />
                <!-- Semantic header block -->
                <rect
                    x="26"
                    y="44"
                    width="228"
                    height="18"
                    rx="5"
                    class="lhv-block fill-brand/15 stroke-brand/45"
                    stroke-width="1"
                    style="animation-delay: 0s"
                />
                <text
                    x="35"
                    y="56"
                    class="fill-brand font-mono text-[8.5px] font-semibold"
                >
                    &lt;header&gt;
                </text>
                <!-- Nav + Main blocks -->
                <rect
                    x="26"
                    y="69"
                    width="64"
                    height="44"
                    rx="6"
                    class="lhv-block fill-muted/70 stroke-border"
                    stroke-width="1"
                    style="animation-delay: 0.45s"
                />
                <text
                    x="34"
                    y="83"
                    class="fill-muted-foreground font-mono text-[8px] font-semibold"
                >
                    &lt;nav&gt;
                </text>
                <rect
                    x="34"
                    y="91"
                    width="42"
                    height="4"
                    rx="2"
                    class="fill-muted-foreground/30"
                />
                <rect
                    x="34"
                    y="100"
                    width="32"
                    height="4"
                    rx="2"
                    class="fill-muted-foreground/20"
                />

                <rect
                    x="98"
                    y="69"
                    width="156"
                    height="44"
                    rx="6"
                    class="lhv-block fill-muted/50 stroke-brand/35"
                    stroke-width="1"
                    style="animation-delay: 0.9s"
                />
                <text
                    x="108"
                    y="83"
                    class="fill-foreground/80 font-mono text-[8px] font-semibold"
                >
                    &lt;main&gt;
                </text>
                <line
                    x1="108"
                    y1="93"
                    x2="236"
                    y2="93"
                    class="lhv-dash stroke-brand"
                    stroke-width="2.2"
                    stroke-linecap="round"
                />
                <rect
                    x="108"
                    y="101"
                    width="88"
                    height="4"
                    rx="2"
                    class="fill-muted-foreground/30"
                />
            </svg>

            <!-- 2. SQL / RELATIONAL TABLES -->
            <svg
                v-else-if="scene === 'sql'"
                viewBox="0 0 280 132"
                class="h-28 w-full max-w-[280px] overflow-visible sm:h-32"
                fill="none"
            >
                <!-- Join connector -->
                <path
                    d="M 114 54 C 140 54, 140 78, 166 78"
                    class="stroke-border"
                    stroke-width="2"
                />
                <path
                    d="M 114 54 C 140 54, 140 78, 166 78"
                    class="lhv-dash stroke-brand"
                    stroke-width="2.2"
                    stroke-linecap="round"
                />
                <!-- Left table -->
                <g class="lhv-float" style="animation-delay: 0s">
                    <rect
                        x="16"
                        y="18"
                        width="98"
                        height="86"
                        rx="10"
                        class="fill-card stroke-border"
                        stroke-width="1.25"
                    />
                    <rect
                        x="16"
                        y="18"
                        width="98"
                        height="22"
                        rx="10"
                        class="fill-brand/15"
                    />
                    <text
                        x="26"
                        y="33"
                        class="fill-brand font-mono text-[9px] font-bold"
                    >
                        USERS
                    </text>
                    <circle
                        cx="28"
                        cy="54"
                        r="3.5"
                        class="lhv-pulse fill-brand"
                    />
                    <rect
                        x="38"
                        y="51"
                        width="62"
                        height="5"
                        rx="2.5"
                        class="fill-muted-foreground/35"
                    />
                    <rect
                        x="26"
                        y="69"
                        width="74"
                        height="5"
                        rx="2.5"
                        class="fill-muted-foreground/25"
                    />
                    <rect
                        x="26"
                        y="84"
                        width="56"
                        height="5"
                        rx="2.5"
                        class="fill-muted-foreground/20"
                    />
                </g>
                <!-- Right table -->
                <g class="lhv-float" style="animation-delay: 0.6s">
                    <rect
                        x="166"
                        y="28"
                        width="98"
                        height="86"
                        rx="10"
                        class="fill-card stroke-border"
                        stroke-width="1.25"
                    />
                    <rect
                        x="166"
                        y="28"
                        width="98"
                        height="22"
                        rx="10"
                        class="fill-brand/15"
                    />
                    <text
                        x="176"
                        y="43"
                        class="fill-brand font-mono text-[9px] font-bold"
                    >
                        RECORDS
                    </text>
                    <rect
                        x="176"
                        y="62"
                        width="68"
                        height="5"
                        rx="2.5"
                        class="fill-muted-foreground/25"
                    />
                    <circle
                        cx="178"
                        cy="78"
                        r="3.5"
                        class="lhv-pulse fill-brand"
                        style="animation-delay: 0.4s"
                    />
                    <rect
                        x="188"
                        y="75"
                        width="62"
                        height="5"
                        rx="2.5"
                        class="fill-muted-foreground/35"
                    />
                    <rect
                        x="176"
                        y="93"
                        width="54"
                        height="5"
                        rx="2.5"
                        class="fill-muted-foreground/20"
                    />
                </g>
            </svg>

            <!-- 3. GIT / CI-CD BRANCH GRAPH -->
            <svg
                v-else-if="scene === 'git'"
                viewBox="0 0 280 132"
                class="h-28 w-full max-w-[280px] overflow-visible sm:h-32"
                fill="none"
            >
                <!-- Main rail -->
                <line
                    x1="28"
                    y1="44"
                    x2="252"
                    y2="44"
                    class="stroke-border"
                    stroke-width="2.5"
                    stroke-linecap="round"
                />
                <line
                    x1="28"
                    y1="44"
                    x2="252"
                    y2="44"
                    class="lhv-dash stroke-brand"
                    stroke-width="2.5"
                    stroke-linecap="round"
                />
                <!-- Feature branch curve -->
                <path
                    d="M 80 44 C 102 44, 102 92, 130 92 L 182 92 C 206 92, 206 44, 232 44"
                    class="stroke-border"
                    stroke-width="2.2"
                />
                <path
                    d="M 80 44 C 102 44, 102 92, 130 92 L 182 92 C 206 92, 206 44, 232 44"
                    class="lhv-dash stroke-brand/80"
                    stroke-width="2.2"
                    stroke-linecap="round"
                    style="animation-delay: 0.5s"
                />
                <!-- Commit nodes -->
                <circle
                    cx="40"
                    cy="44"
                    r="7"
                    class="lhv-pulse fill-brand stroke-card"
                    stroke-width="2.5"
                />
                <circle
                    cx="80"
                    cy="44"
                    r="7"
                    class="lhv-pulse fill-brand stroke-card"
                    stroke-width="2.5"
                    style="animation-delay: 0.3s"
                />
                <circle
                    cx="134"
                    cy="92"
                    r="7"
                    class="lhv-pulse fill-card stroke-brand"
                    stroke-width="2.5"
                    style="animation-delay: 0.6s"
                />
                <circle
                    cx="180"
                    cy="92"
                    r="7"
                    class="lhv-pulse fill-card stroke-brand"
                    stroke-width="2.5"
                    style="animation-delay: 0.9s"
                />
                <circle
                    cx="232"
                    cy="44"
                    r="11"
                    class="lhv-ring stroke-brand"
                    stroke-width="1.5"
                />
                <circle
                    cx="232"
                    cy="44"
                    r="7.5"
                    class="lhv-pulse fill-brand stroke-card"
                    stroke-width="2.5"
                    style="animation-delay: 1.2s"
                />
            </svg>

            <!-- 4. NETWORK / CLOUD / LINUX STACK -->
            <svg
                v-else-if="scene === 'network'"
                viewBox="0 0 280 132"
                class="h-28 w-full max-w-[280px] overflow-visible sm:h-32"
                fill="none"
            >
                <line
                    x1="50"
                    y1="28"
                    x2="50"
                    y2="104"
                    class="lhv-dash stroke-brand"
                    stroke-width="2"
                    stroke-linecap="round"
                />
                <line
                    x1="230"
                    y1="28"
                    x2="230"
                    y2="104"
                    class="lhv-dash stroke-brand"
                    stroke-width="2"
                    stroke-linecap="round"
                    style="animation-delay: 0.6s"
                />
                <g class="lhv-block" style="animation-delay: 0s">
                    <rect
                        x="68"
                        y="16"
                        width="144"
                        height="26"
                        rx="8"
                        class="fill-card stroke-brand/50"
                        stroke-width="1.2"
                    />
                    <circle cx="84" cy="29" r="3.5" class="fill-brand" />
                    <rect
                        x="96"
                        y="26.5"
                        width="86"
                        height="5"
                        rx="2.5"
                        class="fill-muted-foreground/35"
                    />
                </g>
                <g class="lhv-block" style="animation-delay: 0.45s">
                    <rect
                        x="68"
                        y="53"
                        width="144"
                        height="26"
                        rx="8"
                        class="fill-card stroke-border"
                        stroke-width="1.2"
                    />
                    <circle cx="84" cy="66" r="3.5" class="fill-brand/70" />
                    <rect
                        x="96"
                        y="63.5"
                        width="100"
                        height="5"
                        rx="2.5"
                        class="fill-muted-foreground/30"
                    />
                </g>
                <g class="lhv-block" style="animation-delay: 0.9s">
                    <rect
                        x="68"
                        y="90"
                        width="144"
                        height="26"
                        rx="8"
                        class="fill-card stroke-border"
                        stroke-width="1.2"
                    />
                    <circle cx="84" cy="103" r="3.5" class="fill-brand/50" />
                    <rect
                        x="96"
                        y="100.5"
                        width="72"
                        height="5"
                        rx="2.5"
                        class="fill-muted-foreground/25"
                    />
                </g>
            </svg>

            <!-- 5. SECURITY / RADAR SHIELD -->
            <svg
                v-else-if="scene === 'security'"
                viewBox="0 0 280 132"
                class="h-28 w-full max-w-[280px] overflow-visible sm:h-32"
                fill="none"
            >
                <circle
                    cx="140"
                    cy="66"
                    r="50"
                    class="lhv-ring stroke-brand/60"
                    stroke-width="1.4"
                />
                <circle
                    cx="140"
                    cy="66"
                    r="36"
                    class="stroke-border"
                    stroke-width="1.2"
                    stroke-dasharray="4 5"
                />
                <circle
                    cx="140"
                    cy="66"
                    r="24"
                    class="fill-brand/12 stroke-brand/60"
                    stroke-width="1.5"
                />
                <path
                    d="M 140 52 L 152 57 V 67 C 152 74.5 146.5 79.5 140 82 C 133.5 79.5 128 74.5 128 67 V 57 Z"
                    class="lhv-pulse fill-brand/20 stroke-brand"
                    stroke-width="1.75"
                    stroke-linejoin="round"
                />
                <path
                    d="M 135.5 66.5 L 138.8 69.8 L 145 63.2"
                    class="stroke-brand"
                    stroke-width="1.8"
                    stroke-linecap="round"
                    stroke-linejoin="round"
                />
                <circle
                    cx="72"
                    cy="40"
                    r="4"
                    class="lhv-pulse fill-brand/70"
                    style="animation-delay: 0.3s"
                />
                <circle
                    cx="208"
                    cy="40"
                    r="4"
                    class="lhv-pulse fill-brand/70"
                    style="animation-delay: 0.6s"
                />
                <circle
                    cx="72"
                    cy="92"
                    r="4"
                    class="lhv-pulse fill-brand/70"
                    style="animation-delay: 0.9s"
                />
                <circle
                    cx="208"
                    cy="92"
                    r="4"
                    class="lhv-pulse fill-brand/70"
                    style="animation-delay: 1.2s"
                />
                <line
                    x1="76"
                    y1="42"
                    x2="112"
                    y2="57"
                    class="lhv-dash stroke-border"
                    stroke-width="1.4"
                />
                <line
                    x1="204"
                    y1="42"
                    x2="168"
                    y2="57"
                    class="lhv-dash stroke-border"
                    stroke-width="1.4"
                />
                <line
                    x1="76"
                    y1="90"
                    x2="112"
                    y2="75"
                    class="lhv-dash stroke-border"
                    stroke-width="1.4"
                />
                <line
                    x1="204"
                    y1="90"
                    x2="168"
                    y2="75"
                    class="lhv-dash stroke-border"
                    stroke-width="1.4"
                />
            </svg>

            <!-- 6. ALGORITHMS / AI / PYTHON NODE SIGNAL -->
            <svg
                v-else
                viewBox="0 0 280 132"
                class="h-28 w-full max-w-[280px] overflow-visible sm:h-32"
                fill="none"
            >
                <path
                    d="M 38 92 Q 92 22, 140 64 T 242 36"
                    class="stroke-border"
                    stroke-width="2"
                />
                <path
                    d="M 38 92 Q 92 22, 140 64 T 242 36"
                    class="lhv-dash stroke-brand"
                    stroke-width="2.4"
                    stroke-linecap="round"
                />
                <line
                    x1="38"
                    y1="92"
                    x2="140"
                    y2="104"
                    class="stroke-border"
                    stroke-width="1.3"
                />
                <line
                    x1="140"
                    y1="104"
                    x2="242"
                    y2="36"
                    class="stroke-border"
                    stroke-width="1.3"
                />
                <circle
                    cx="38"
                    cy="92"
                    r="8"
                    class="lhv-pulse fill-brand stroke-card"
                    stroke-width="2.5"
                />
                <circle
                    cx="140"
                    cy="64"
                    r="12"
                    class="lhv-ring stroke-brand"
                    stroke-width="1.4"
                />
                <circle
                    cx="140"
                    cy="64"
                    r="8.5"
                    class="lhv-pulse fill-brand stroke-card"
                    stroke-width="2.5"
                    style="animation-delay: 0.45s"
                />
                <circle
                    cx="140"
                    cy="104"
                    r="6"
                    class="lhv-pulse fill-card stroke-brand"
                    stroke-width="2"
                    style="animation-delay: 0.75s"
                />
                <circle
                    cx="242"
                    cy="36"
                    r="8"
                    class="lhv-pulse fill-brand stroke-card"
                    stroke-width="2.5"
                    style="animation-delay: 0.9s"
                />
            </svg>
        </div>
    </div>
</template>

<style scoped>
.lhv-grid {
    background-image: radial-gradient(
        circle,
        color-mix(in srgb, var(--color-foreground) 12%, transparent) 1px,
        transparent 1px
    );
    background-size: 18px 18px;
    opacity: 0.55;
}

@media (prefers-reduced-motion: no-preference) {
    .lhv-dash {
        stroke-dasharray: 10 10;
        animation: lhv-flow 2.4s linear infinite;
    }

    .lhv-pulse {
        transform-box: fill-box;
        transform-origin: center;
        animation: lhv-pulse 2.6s ease-in-out infinite;
    }

    .lhv-ring {
        transform-box: fill-box;
        transform-origin: center;
        animation: lhv-ring 2.6s cubic-bezier(0.22, 1, 0.36, 1) infinite;
    }

    .lhv-block {
        animation: lhv-block 2.8s ease-in-out infinite;
    }

    .lhv-float {
        animation: lhv-float 3.2s ease-in-out infinite;
    }

    .lhv-live-dot {
        animation: lhv-live 2s ease-in-out infinite;
    }
}

@keyframes lhv-flow {
    to {
        stroke-dashoffset: -40;
    }
}

@keyframes lhv-pulse {
    0%,
    100% {
        transform: scale(1);
        opacity: 1;
    }
    50% {
        transform: scale(1.16);
        opacity: 0.78;
    }
}

@keyframes lhv-ring {
    0% {
        transform: scale(0.85);
        opacity: 0.65;
    }
    75%,
    100% {
        transform: scale(1.55);
        opacity: 0;
    }
}

@keyframes lhv-block {
    0%,
    100% {
        opacity: 1;
    }
    50% {
        opacity: 0.68;
    }
}

@keyframes lhv-float {
    0%,
    100% {
        transform: translateY(0);
    }
    50% {
        transform: translateY(-3px);
    }
}

@keyframes lhv-live {
    0%,
    100% {
        opacity: 1;
    }
    50% {
        opacity: 0.35;
    }
}
</style>
