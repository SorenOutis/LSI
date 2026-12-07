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
    certificate_status?: 'enabled' | 'coming_soon' | 'disabled';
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
            return 'clamp(0.75rem, 3.2cqw, 1.75rem)';
        case 'lg':
            return 'clamp(1rem, 5cqw, 2.75rem)';
        case 'xl':
            return 'clamp(1.15rem, 6cqw, 3.25rem)';
        default:
            return 'clamp(0.9rem, 4.1cqw, 2.25rem)';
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

const safeSlug = computed(
    () =>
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
    <div class="flex min-h-0 flex-col gap-3">
        <!-- Viewport-fitted Certificate Stage (zero scrolling on desktop, tablet & mobile) -->
        <div class="flex min-h-0 flex-1 items-center justify-center">
            <!-- Uploaded Admin Certificate Template with Dynamic Student Name Overlay -->
            <div
                v-if="certificate.template_image_url"
                data-testid="certificate-template-preview"
                class="@container relative inline-flex max-w-full overflow-hidden rounded-2xl border border-border/70 bg-white shadow-sm"
            >
                <img
                    :src="certificate.template_image_url"
                    :alt="`${certificate.course_name} certificate`"
                    class="block max-h-[calc(92dvh-11.5rem)] w-auto max-w-full object-contain select-none"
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
                    class="pointer-events-none absolute w-[70%] -translate-x-1/2 -translate-y-1/2 text-center font-medium"
                    :style="{
                        left: `${certificate.config.name_x}%`,
                        top: `${certificate.config.date_y}%`,
                        color: certificate.config.name_color,
                        fontSize: 'clamp(0.6rem, 1.8cqw, 0.9rem)',
                    }"
                >
                    {{ certificate.issued_date_label }}
                </div>
                <div
                    v-if="certificate.config.show_code"
                    class="pointer-events-none absolute right-[4%] bottom-[3.5%] font-mono font-semibold opacity-75"
                    :style="{
                        color: certificate.config.name_color,
                        fontSize: 'clamp(0.5rem, 1.4cqw, 0.75rem)',
                    }"
                >
                    ID: {{ certificate.certificate_code }}
                </div>
            </div>

            <!-- Built-in Formal Certificate Fallback (scales proportionally via @container + viewport height clamp) -->
            <div
                v-else
                data-testid="certificate-fallback-preview"
                class="@container relative mx-auto flex aspect-[1600/1130] flex-col items-center justify-between overflow-hidden rounded-2xl border-[3px] border-foreground/80 bg-[#fcfbf7] p-[4.5cqw] text-center text-[#111827] shadow-sm sm:border-4"
                style="width: min(100%, calc((92dvh - 11.5rem) * 1.4159))"
            >
                <div
                    class="pointer-events-none absolute inset-[2.4cqw] rounded-xl border border-[#d1d5db]"
                    aria-hidden="true"
                ></div>

                <div
                    class="relative z-10 flex flex-col items-center gap-[1.2cqw]"
                >
                    <span
                        class="flex h-[6.5cqw] max-h-12 min-h-7 w-[6.5cqw] max-w-12 min-w-7 items-center justify-center rounded-full bg-emerald-600/12 text-emerald-700"
                    >
                        <Award
                            class="h-[3.6cqw] max-h-6 min-h-4 w-[3.6cqw] max-w-6 min-w-4"
                        />
                    </span>
                    <p
                        class="font-bold tracking-[0.22em] text-[#6b7280] uppercase"
                        style="font-size: clamp(0.55rem, 1.5cqw, 0.8rem)"
                    >
                        Certificate of Completion
                    </p>
                </div>

                <div class="relative z-10 space-y-[1.4cqw]">
                    <p
                        class="text-[#4b5563]"
                        style="font-size: clamp(0.65rem, 1.8cqw, 0.95rem)"
                    >
                        This certifies that
                    </p>
                    <p
                        data-testid="certificate-student-name"
                        class="font-serif leading-tight font-bold tracking-tight text-[#111827]"
                        style="font-size: clamp(1.05rem, 4.8cqw, 2.5rem)"
                    >
                        {{ certificate.student_name }}
                    </p>
                    <p
                        class="text-[#4b5563]"
                        style="font-size: clamp(0.65rem, 1.8cqw, 0.95rem)"
                    >
                        has successfully completed the course
                    </p>
                    <p
                        class="leading-snug font-bold tracking-tight text-[#111827]"
                        style="font-size: clamp(0.8rem, 2.8cqw, 1.5rem)"
                    >
                        {{ certificate.course_name }}
                    </p>
                </div>

                <div
                    class="relative z-10 flex w-full items-center justify-between gap-2 border-t border-[#e5e7eb] pt-[2cqw] text-[#6b7280]"
                    style="font-size: clamp(0.55rem, 1.5cqw, 0.8rem)"
                >
                    <span>Issued {{ certificate.issued_date_label }}</span>
                    <span class="font-mono font-semibold">
                        {{ certificate.certificate_code }}
                    </span>
                </div>
            </div>
        </div>

        <p
            v-if="downloadError"
            class="shrink-0 text-center text-xs font-medium text-amber-600 dark:text-amber-400"
        >
            {{ downloadError }}
        </p>

        <div
            class="flex shrink-0 flex-wrap items-center justify-end gap-2 print:hidden"
        >
            <button
                type="button"
                class="inline-flex min-h-11 flex-1 cursor-pointer items-center justify-center gap-1.5 rounded-xl border border-border bg-card px-4 text-xs font-semibold text-foreground transition-colors hover:bg-muted sm:flex-none"
                @click="printCertificate"
            >
                <Printer class="h-4 w-4" />
                Print / Save PDF
            </button>
            <button
                type="button"
                :disabled="downloading"
                class="inline-flex min-h-11 flex-1 cursor-pointer items-center justify-center gap-1.5 rounded-xl bg-foreground px-4 text-xs font-semibold text-background transition-opacity hover:opacity-90 disabled:opacity-50 sm:flex-none"
                @click="downloadPng"
            >
                <Download class="h-4 w-4" />
                {{ downloading ? 'Preparing…' : 'Download PNG' }}
            </button>
        </div>
    </div>
</template>
