<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import {
    Award,
    Calendar,
    CheckCircle2,
    ShieldAlert,
    ShieldCheck,
    UserCheck,
} from 'lucide-vue-next';

interface VerifiedCertificate {
    certificate_code: string;
    verification_code: string;
    student_name: string;
    course_name: string;
    issued_date_label: string;
    signatory_name: string | null;
    signatory_title: string | null;
    sections: string[];
}

defineProps<{
    queryCode: string;
    valid: boolean;
    released?: boolean;
    certificate: VerifiedCertificate | null;
}>();
</script>

<template>
    <Head
        :title="
            valid && certificate
                ? `Verified Certificate · ${certificate.certificate_code}`
                : 'Certificate Verification'
        "
    />

    <div
        class="flex min-h-screen items-center justify-center bg-background p-4 text-foreground sm:p-8"
    >
        <div
            class="w-full max-w-xl rounded-3xl border border-border/80 bg-card p-6 shadow-lg sm:p-8"
        >
            <div v-if="valid && certificate" class="space-y-6">
                <div class="flex items-start gap-3">
                    <span
                        class="flex h-12 w-12 shrink-0 items-center justify-center rounded-2xl bg-emerald-500/15 text-emerald-600 dark:text-emerald-400"
                    >
                        <ShieldCheck class="h-6 w-6" />
                    </span>
                    <div>
                        <span
                            v-if="released === false"
                            data-testid="verify-release-pending"
                            class="inline-flex items-center gap-1 rounded-full bg-amber-600 px-2.5 py-0.5 text-[11px] font-semibold text-white"
                        >
                            <Award class="h-3 w-3" />
                            Release Pending
                        </span>
                        <span
                            v-else
                            class="inline-flex items-center gap-1 rounded-full bg-emerald-600 px-2.5 py-0.5 text-[11px] font-semibold text-white"
                        >
                            <CheckCircle2 class="h-3 w-3" />
                            Authentic Certificate
                        </span>
                        <h1
                            class="mt-1.5 text-xl font-semibold tracking-tight sm:text-2xl"
                        >
                            {{ certificate.course_name }}
                        </h1>
                        <p class="mt-0.5 text-xs text-muted-foreground">
                            {{
                                released === false
                                    ? 'Course completed. Official certificate release is pending payment confirmation.'
                                    : 'Verified against official platform records.'
                            }}
                        </p>
                    </div>
                </div>

                <dl
                    class="grid grid-cols-1 gap-3 rounded-2xl border border-border/70 bg-muted/30 p-4 text-sm sm:grid-cols-2"
                >
                    <div>
                        <dt
                            class="text-[11px] font-semibold tracking-wider text-muted-foreground uppercase"
                        >
                            Awarded To
                        </dt>
                        <dd class="mt-1 font-semibold text-foreground">
                            {{ certificate.student_name }}
                        </dd>
                    </div>
                    <div>
                        <dt
                            class="flex items-center gap-1 text-[11px] font-semibold tracking-wider text-muted-foreground uppercase"
                        >
                            <Calendar class="h-3 w-3" />
                            Date of Completion
                        </dt>
                        <dd class="mt-1 font-semibold text-foreground">
                            {{ certificate.issued_date_label }}
                        </dd>
                    </div>
                    <div>
                        <dt
                            class="text-[11px] font-semibold tracking-wider text-muted-foreground uppercase"
                        >
                            Certificate ID
                        </dt>
                        <dd class="mt-1 font-mono text-xs font-semibold">
                            {{ certificate.certificate_code }}
                        </dd>
                    </div>
                    <div>
                        <dt
                            class="text-[11px] font-semibold tracking-wider text-muted-foreground uppercase"
                        >
                            Verify ID
                        </dt>
                        <dd
                            class="mt-1 font-mono text-xs font-semibold text-emerald-700 dark:text-emerald-400"
                        >
                            {{ certificate.verification_code }}
                        </dd>
                    </div>
                    <div v-if="certificate.sections.length > 0">
                        <dt
                            class="text-[11px] font-semibold tracking-wider text-muted-foreground uppercase"
                        >
                            Section
                        </dt>
                        <dd class="mt-1 font-medium text-foreground">
                            {{ certificate.sections.join(', ') }}
                        </dd>
                    </div>
                    <div v-if="certificate.signatory_name">
                        <dt
                            class="flex items-center gap-1 text-[11px] font-semibold tracking-wider text-muted-foreground uppercase"
                        >
                            <UserCheck class="h-3 w-3" />
                            Authorized Signatory
                        </dt>
                        <dd class="mt-1 font-medium text-foreground">
                            {{ certificate.signatory_name }}
                            <span
                                v-if="certificate.signatory_title"
                                class="block text-xs text-muted-foreground"
                            >
                                {{ certificate.signatory_title }}
                            </span>
                        </dd>
                    </div>
                </dl>
            </div>

            <div v-else class="space-y-4 text-center">
                <span
                    class="mx-auto flex h-12 w-12 items-center justify-center rounded-2xl bg-rose-500/15 text-rose-600 dark:text-rose-400"
                >
                    <ShieldAlert class="h-6 w-6" />
                </span>
                <div>
                    <h1 class="text-lg font-semibold tracking-tight">
                        Certificate Not Found
                    </h1>
                    <p class="mt-1 text-sm text-muted-foreground">
                        No issued certificate matches
                        <span class="font-mono font-semibold text-foreground">{{
                            queryCode
                        }}</span
                        >.
                    </p>
                </div>
                <div
                    class="inline-flex items-center gap-1.5 rounded-xl border border-border/70 bg-muted/40 px-3 py-1.5 text-xs text-muted-foreground"
                >
                    <Award class="h-3.5 w-3.5" />
                    Double-check the Certificate ID or Verify ID printed on the
                    document.
                </div>
            </div>
        </div>
    </div>
</template>
