<script setup lang="ts">
import { Award, Download, Printer } from 'lucide-vue-next';
import { computed, ref } from 'vue';

export interface CertificateConfig {
    name_x: number;
    name_y: number;
    name_color: string;
    name_size: 'sm' | 'md' | 'lg' | 'xl' | string;
    show_date: boolean;
    date_y: number;
    show_code: boolean;
}

export interface CertificateRecord {
    id: number;
    certificate_code: string;
    issued_at: string;
    issued_date_label: string;
    student_name: string;
    course_id: number;
    course_name: string;
    course_description: string | null;
    total_lessons: number;
    template_image_url: string | null;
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

const downloading = ref(false);
const downloadError = ref<string | null>(null);

const nameFontSizeCss = computed(() => {
    switch (props.certificate.config.name_size) {
        case 'sm':
            return 'clamp(0.95rem, 2.4vw, 1.75rem)';
        case 'lg':
            return 'clamp(1.35rem, 3.8vw, 2.75rem)';
        case 'xl':
            return 'clamp(1.6rem, 4.5vw, 3.25rem)';
        default:
            return 'clamp(1.15rem, 3.1vw, 2.25rem)';
    }
});

const nameFontRatio = computed(() => {
    switch (props.certificate.config.name_size) {
        case 'sm':
            return 0.036;
        case 'lg':
            return 0.056;
        case 'xl':
            return 0.068;
        default:
            return 0.046;
    }
});

const safeSlug = computed(() =>
    props.certificate.course_name
        .toLowerCase()
        .replace(/[^a-z0-9]+/g, '-')
        .replace(/(^-|-$)/g, '') || 'certificate',
);

const printCertificate = (): void => {
    if (typeof window !== 'undefined') {
        window.print();
    }
};

const downloadPng = async (): Promise<void> => {
    if (downloading.value || typeof document === 'undefined') return;

    downloading.value = true;
    downloadError.value = null;

    try {
        const canvas = document.createElement('canvas');
        const ctx = canvas.getContext('2d');

        if (!ctx) {
            throw new Error('Canvas unavailable.');
        }

        const cfg = props.certificate.config;

        if (props.certificate.template_image_url) {
            const img = await new Promise<HTMLImageElement>(
                (resolve, reject) => {
                    const image = new Image();
                    image.crossOrigin = 'anonymous';
                    image.onload = () => resolve(image);
                    image.onerror = () =>
                        reject(new Error('Could not load certificate image.'));
                    image.src = props.certificate.template_image_url as string;
                },
            );

            canvas.width = img.naturalWidth || 1600;
            canvas.height = img.naturalHeight || 1130;
            ctx.drawImage(img, 0, 0, canvas.width, canvas.height);

            const fontSize = Math.round(canvas.width * nameFontRatio.value);
            ctx.fillStyle = cfg.name_color || '#111827';
            ctx.font = `700 ${fontSize}px Georgia, "Times New Roman", serif`;
            ctx.textAlign = 'center';
            ctx.textBaseline = 'middle';
            ctx.fillText(
                props.certificate.student_name,
                (canvas.width * cfg.name_x) / 100,
                (canvas.height * cfg.name_y) / 100,
            );

            if (cfg.show_date) {
                const dateSize = Math.max(14, Math.round(canvas.width * 0.018));
                ctx.font = `500 ${dateSize}px system-ui, -apple-system, sans-serif`;
                ctx.fillText(
                    props.certificate.issued_date_label,
                    (canvas.width * cfg.name_x) / 100,
                    (canvas.height * cfg.date_y) / 100,
                );
            }

            if (cfg.show_code) {
                const codeSize = Math.max(12, Math.round(canvas.width * 0.013));
                ctx.font = `600 ${codeSize}px ui-monospace, monospace`;
                ctx.textAlign = 'right';
                ctx.fillText(
                    `ID: ${props.certificate.certificate_code}`,
                    canvas.width * 0.94,
                    canvas.height * 0.94,
                );
            }
        } else {
            canvas.width = 1600;
            canvas.height = 1130;

            ctx.fillStyle = '#fcfbf7';
            ctx.fillRect(0, 0, canvas.width, canvas.height);

            ctx.strokeStyle = '#1f2937';
            ctx.lineWidth = 10;
            ctx.strokeRect(48, 48, canvas.width - 96, canvas.height - 96);

            ctx.strokeStyle = '#d1d5db';
            ctx.lineWidth = 3;
            ctx.strokeRect(70, 70, canvas.width - 140, canvas.height - 140);

            ctx.textAlign = 'center';
            ctx.fillStyle = '#6b7280';
            ctx.font = '700 24px system-ui, -apple-system, sans-serif';
            ctx.fillText('CERTIFICATE OF COMPLETION', canvas.width / 2, 230);

            ctx.fillStyle = '#4b5563';
            ctx.font = '400 28px system-ui, -apple-system, sans-serif';
            ctx.fillText('This certifies that', canvas.width / 2, 340);

            ctx.fillStyle = '#111827';
            ctx.font = '700 76px Georgia, "Times New Roman", serif';
            ctx.fillText(props.certificate.student_name, canvas.width / 2, 465);

            ctx.fillStyle = '#4b5563';
            ctx.font = '400 28px system-ui, -apple-system, sans-serif';
            ctx.fillText(
                'has successfully completed the course',
                canvas.width / 2,
                575,
            );

            ctx.fillStyle = '#111827';
            ctx.font = '700 48px system-ui, -apple-system, sans-serif';
            ctx.fillText(props.certificate.course_name, canvas.width / 2, 665);

            ctx.fillStyle = '#6b7280';
            ctx.font = '500 24px system-ui, -apple-system, sans-serif';
            ctx.fillText(
                `Issued ${props.certificate.issued_date_label}`,
                canvas.width / 2,
                840,
            );

            ctx.font = '600 20px ui-monospace, monospace';
            ctx.fillText(
                `Certificate ID: ${props.certificate.certificate_code}`,
                canvas.width / 2,
                910,
            );
        }

        const link = document.createElement('a');
        link.download = `certificate-${safeSlug.value}.png`;
        link.href = canvas.toDataURL('image/png');
        link.click();
    } catch {
        downloadError.value =
            'Direct PNG download was blocked by the browser. Use Print / Save PDF instead.';
    } finally {
        downloading.value = false;
    }
};
</script>

<template>
    <div class="space-y-4">
        <!-- Uploaded Admin Certificate Template with Dynamic Student Name Overlay -->
        <div
            v-if="certificate.template_image_url"
            data-testid="certificate-template-preview"
            class="relative mx-auto w-full overflow-hidden rounded-2xl border border-border/70 bg-white shadow-sm"
        >
            <img
                :src="certificate.template_image_url"
                :alt="`${certificate.course_name} certificate`"
                class="block h-auto w-full select-none"
            />
            <div
                data-testid="certificate-student-name"
                class="pointer-events-none absolute w-[82%] -translate-x-1/2 -translate-y-1/2 text-center font-serif leading-tight font-bold tracking-tight"
                :style="{
                    left: `${certificate.config.name_x}%`,
                    top: `${certificate.config.name_y}%`,
                    color: certificate.config.name_color,
                    fontSize: nameFontSizeCss,
                }"
            >
                {{ certificate.student_name }}
            </div>
            <div
                v-if="certificate.config.show_date"
                class="pointer-events-none absolute w-[70%] -translate-x-1/2 -translate-y-1/2 text-center text-xs font-medium sm:text-sm"
                :style="{
                    left: `${certificate.config.name_x}%`,
                    top: `${certificate.config.date_y}%`,
                    color: certificate.config.name_color,
                }"
            >
                {{ certificate.issued_date_label }}
            </div>
            <div
                v-if="certificate.config.show_code"
                class="pointer-events-none absolute right-[5%] bottom-[4%] font-mono text-[10px] font-semibold opacity-75 sm:text-xs"
                :style="{ color: certificate.config.name_color }"
            >
                ID: {{ certificate.certificate_code }}
            </div>
        </div>

        <!-- Built-in Formal Certificate Fallback (when no custom template is uploaded yet) -->
        <div
            v-else
            data-testid="certificate-fallback-preview"
            class="relative mx-auto flex aspect-[1600/1130] w-full flex-col items-center justify-between overflow-hidden rounded-2xl border-4 border-foreground/80 bg-[#fcfbf7] p-6 text-center text-[#111827] shadow-sm sm:p-10"
        >
            <div
                class="pointer-events-none absolute inset-3 rounded-xl border border-[#d1d5db]"
                aria-hidden="true"
            ></div>

            <div class="relative z-10 flex flex-col items-center gap-2">
                <span
                    class="flex h-11 w-11 items-center justify-center rounded-full bg-emerald-600/12 text-emerald-700"
                >
                    <Award class="h-6 w-6" />
                </span>
                <p
                    class="text-[10px] font-bold tracking-[0.24em] text-[#6b7280] uppercase sm:text-xs"
                >
                    Certificate of Completion
                </p>
            </div>

            <div class="relative z-10 space-y-2 sm:space-y-3">
                <p class="text-xs text-[#4b5563] sm:text-sm">
                    This certifies that
                </p>
                <p
                    data-testid="certificate-student-name"
                    class="font-serif text-2xl font-bold tracking-tight text-[#111827] sm:text-4xl"
                >
                    {{ certificate.student_name }}
                </p>
                <p class="text-xs text-[#4b5563] sm:text-sm">
                    has successfully completed the course
                </p>
                <p
                    class="text-base font-bold tracking-tight text-[#111827] sm:text-2xl"
                >
                    {{ certificate.course_name }}
                </p>
            </div>

            <div
                class="relative z-10 flex w-full flex-wrap items-center justify-between gap-2 border-t border-[#e5e7eb] pt-3 text-[11px] text-[#6b7280] sm:text-xs"
            >
                <span>Issued {{ certificate.issued_date_label }}</span>
                <span class="font-mono font-semibold">
                    {{ certificate.certificate_code }}
                </span>
            </div>
        </div>

        <p
            v-if="downloadError"
            class="text-center text-xs font-medium text-amber-600 dark:text-amber-400"
        >
            {{ downloadError }}
        </p>

        <div class="flex flex-wrap items-center justify-end gap-2 print:hidden">
            <button
                type="button"
                class="inline-flex min-h-11 cursor-pointer items-center gap-1.5 rounded-xl border border-border bg-card px-4 text-xs font-semibold text-foreground transition-colors hover:bg-muted"
                @click="printCertificate"
            >
                <Printer class="h-4 w-4" />
                Print / Save PDF
            </button>
            <button
                type="button"
                :disabled="downloading"
                class="inline-flex min-h-11 cursor-pointer items-center gap-1.5 rounded-xl bg-foreground px-4 text-xs font-semibold text-background transition-opacity hover:opacity-90 disabled:opacity-50"
                @click="downloadPng"
            >
                <Download class="h-4 w-4" />
                {{ downloading ? 'Preparing…' : 'Download PNG' }}
            </button>
        </div>
    </div>
</template>
