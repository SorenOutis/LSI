<script setup lang="ts">
import {
    Download,
    ExternalLink,
    Loader2,
    Printer,
    ShieldCheck,
} from 'lucide-vue-next';
import { ref, watch } from 'vue';

export interface CertificateConfig {
    name_x: number;
    name_y: number;
    name_color: string;
    name_size: 'sm' | 'md' | 'lg' | 'xl' | string;
    show_date: boolean;
    date_x?: number;
    date_y: number;
    signature_x?: number;
    signature_y?: number;
    show_qr?: boolean;
    qr_x?: number;
    qr_y?: number;
    qr_size?: number;
    show_code: boolean;
    code_size?: 'sm' | 'md' | 'lg' | 'xl' | string;
    code_x?: number;
    code_y?: number;
    verify_x?: number;
    verify_y?: number;
}

export interface CertificateRecord {
    id: number;
    uuid?: string;
    certificate_code: string;
    verification_code: string;
    public_url?: string;
    verify_url?: string;
    render_url: string;
    download_url: string;
    issued_at: string;
    issued_date_label: string;
    student_name: string;
    course_id: number;
    course_name: string;
    course_description: string | null;
    certificate_status?: 'enabled' | 'coming_soon' | 'disabled';
    total_lessons: number;
    has_template?: boolean;
    signatory_name?: string | null;
    signatory_title?: string | null;
    config: CertificateConfig;
    learner_badge: {
        name: string;
        description: string | null;
        image_url: string | null;
    };
}

const props = defineProps<{
    certificate: CertificateRecord;
}>();

const imageLoaded = ref(false);
const imageError = ref(false);

watch(
    () => props.certificate.render_url,
    () => {
        imageLoaded.value = false;
        imageError.value = false;
    },
);

const printCertificate = (): void => {
    if (typeof window !== 'undefined') {
        window.print();
    }
};
</script>

<template>
    <div class="flex min-h-0 flex-col gap-3">
        <!-- Server-Rendered Personalized Certificate Stage (blank templates are never exposed to the browser) -->
        <div class="flex min-h-0 flex-1 items-center justify-center">
            <div
                data-testid="certificate-rendered-preview"
                class="relative inline-flex max-w-full overflow-hidden rounded-2xl border border-border/70 bg-zinc-950 shadow-sm select-none"
                @contextmenu.prevent
                @dragstart.prevent
            >
                <div
                    v-if="!imageLoaded && !imageError"
                    data-testid="certificate-preview-loading"
                    class="flex aspect-[1600/1130] w-[min(100%,46rem)] flex-col items-center justify-center gap-3 p-8 text-center text-zinc-300"
                    role="status"
                    aria-live="polite"
                >
                    <Loader2 class="h-7 w-7 animate-spin text-zinc-400" />
                    <p class="text-sm font-medium text-zinc-200">
                        Rendering your certificate…
                    </p>
                    <p class="text-xs text-zinc-400">
                        This only takes a moment.
                    </p>
                </div>
                <img
                    v-if="!imageError"
                    :src="props.certificate.render_url"
                    :alt="`${props.certificate.course_name} certificate for ${props.certificate.student_name}`"
                    draggable="false"
                    class="pointer-events-none block max-h-[calc(92dvh-12.5rem)] w-auto max-w-full object-contain transition-opacity duration-200 select-none"
                    :class="
                        imageLoaded
                            ? 'opacity-100'
                            : 'pointer-events-none absolute inset-0 opacity-0'
                    "
                    @load="imageLoaded = true"
                    @error="imageError = true"
                />
                <div
                    v-else
                    class="flex aspect-[1600/1130] w-[min(100%,46rem)] flex-col items-center justify-center gap-2 p-8 text-center text-white"
                >
                    <p class="text-sm font-semibold">
                        Could not load certificate preview.
                    </p>
                    <p class="text-xs text-zinc-400">
                        Use Download PNG below to save your verified
                        certificate.
                    </p>
                </div>
                <!-- Transparent interaction shield prevents right-click "Open image in new tab" or dragging -->
                <div
                    class="absolute inset-0 z-10 cursor-default"
                    aria-hidden="true"
                    @contextmenu.prevent
                    @dragstart.prevent
                ></div>
            </div>
        </div>

        <div
            class="flex shrink-0 flex-wrap items-center justify-between gap-2 print:hidden"
        >
            <div
                class="flex flex-wrap items-center gap-2 text-[11px] text-muted-foreground"
            >
                <span
                    class="inline-flex items-center gap-1 rounded-lg border border-border/70 bg-muted/50 px-2.5 py-1 font-mono font-medium text-foreground"
                >
                    ID: {{ props.certificate.certificate_code }}
                </span>
                <a
                    v-if="
                        props.certificate.verify_url &&
                        props.certificate.verification_code
                    "
                    :href="props.certificate.verify_url"
                    target="_blank"
                    rel="noopener noreferrer"
                    data-testid="certificate-verify-link"
                    class="inline-flex items-center gap-1 rounded-lg border border-emerald-500/30 bg-emerald-500/10 px-2.5 py-1 font-mono font-semibold text-emerald-700 transition-colors hover:bg-emerald-500/15 dark:text-emerald-300"
                >
                    <ShieldCheck class="h-3.5 w-3.5" />
                    Verify: {{ props.certificate.verification_code }}
                    <ExternalLink class="h-3 w-3 opacity-70" />
                </a>
            </div>

            <div
                class="flex flex-1 flex-wrap items-center justify-end gap-2 sm:flex-none"
            >
                <button
                    type="button"
                    class="inline-flex min-h-11 flex-1 cursor-pointer items-center justify-center gap-1.5 rounded-xl border border-border bg-card px-4 text-xs font-semibold text-foreground transition-colors hover:bg-muted sm:flex-none"
                    @click="printCertificate"
                >
                    <Printer class="h-4 w-4" />
                    Print / Save PDF
                </button>
                <a
                    :href="props.certificate.download_url"
                    download
                    data-testid="certificate-download-link"
                    class="inline-flex min-h-11 flex-1 cursor-pointer items-center justify-center gap-1.5 rounded-xl bg-foreground px-4 text-xs font-semibold text-background transition-opacity hover:opacity-90 sm:flex-none"
                >
                    <Download class="h-4 w-4" />
                    Download PNG
                </a>
            </div>
        </div>
    </div>
</template>
