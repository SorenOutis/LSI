<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import axios from 'axios';
import {
    AlertCircle,
    CheckCircle2,
    Loader2,
    MailCheck,
    School,
    ShieldCheck,
} from 'lucide-vue-next';
import { ref } from 'vue';

const props = defineProps<{
    inviteError?: string | null;
    isLoggedInStudent?: boolean;
}>();

const name = ref('');
const email = ref('');
const workspaceName = ref('');
const schoolLevel = ref<'senior_high' | 'college'>('senior_high');
const notes = ref('');

const submitting = ref(false);
const errorMessage = ref('');
const fieldErrors = ref<Record<string, string>>({});
const submittedEmail = ref<string | null>(null);

const submitRequest = async (): Promise<void> => {
    if (submitting.value) {
        return;
    }

    errorMessage.value = '';
    fieldErrors.value = {};
    submitting.value = true;

    try {
        const { data } = await axios.post<{
            ok: boolean;
            email: string;
            message: string;
        }>('/educator/onboarding/request', {
            name: name.value.trim(),
            email: email.value.trim(),
            workspace_name: workspaceName.value.trim(),
            school_level: schoolLevel.value,
            notes: notes.value.trim() || null,
        });

        submittedEmail.value = data.email;
    } catch (error: unknown) {
        const responseData = (
            error as {
                response?: {
                    data?: {
                        message?: string;
                        errors?: Record<string, string[]>;
                    };
                };
            }
        )?.response?.data;

        if (responseData?.errors) {
            for (const [key, messages] of Object.entries(responseData.errors)) {
                if (messages[0]) {
                    fieldErrors.value[key] = messages[0];
                }
            }
        }

        errorMessage.value =
            responseData?.message ||
            'Could not submit your request right now. Please check your details and try again.';
    } finally {
        submitting.value = false;
    }
};
</script>

<template>
    <div
        data-testid="educator-access-request-card"
        class="relative z-10 w-full max-w-lg rounded-3xl border border-zinc-200/80 bg-white/95 p-6 shadow-[0_12px_40px_rgba(0,0,0,0.06)] backdrop-blur-md sm:p-8 dark:border-white/10 dark:bg-zinc-900/95"
        @click.stop
    >
        <template v-if="submittedEmail">
            <div class="space-y-4 text-center">
                <div
                    class="mx-auto flex h-12 w-12 items-center justify-center rounded-2xl bg-emerald-500/12 text-emerald-600 dark:bg-emerald-400/15 dark:text-emerald-300"
                >
                    <MailCheck class="h-6 w-6" />
                </div>
                <div class="space-y-1.5">
                    <h1
                        data-testid="educator-request-submitted-title"
                        class="text-2xl font-bold tracking-tight text-zinc-950 dark:text-white"
                    >
                        Request sent for review
                    </h1>
                    <p
                        class="text-sm leading-relaxed text-zinc-600 dark:text-zinc-400"
                    >
                        We notified the LSI team. Once approved, we'll email a
                        verified, single-use setup link to
                        <strong
                            class="font-semibold text-zinc-950 dark:text-white"
                            >{{ submittedEmail }}</strong
                        >.
                    </p>
                </div>
                <div
                    class="rounded-2xl border border-zinc-200/70 bg-zinc-50/80 px-4 py-3 text-left text-xs text-zinc-600 dark:border-white/10 dark:bg-white/[0.04] dark:text-zinc-300"
                >
                    <div class="flex items-start gap-2">
                        <CheckCircle2
                            class="mt-0.5 h-4 w-4 shrink-0 text-emerald-600 dark:text-emerald-400"
                        />
                        <span>
                            Your 14-day free trial starts only after you open
                            your email invite and finish setting up your
                            workspace.
                        </span>
                    </div>
                </div>
                <Link
                    href="/"
                    class="inline-flex h-11 w-full items-center justify-center rounded-full bg-zinc-950 px-5 text-sm font-semibold text-white transition hover:opacity-90 dark:bg-white dark:text-zinc-950"
                >
                    Back to Home
                </Link>
            </div>
        </template>

        <template v-else>
            <div class="space-y-2">
                <span
                    class="inline-flex items-center gap-1.5 rounded-full bg-amber-500/12 px-3 py-1 text-[11px] font-bold tracking-wider text-amber-700 uppercase dark:bg-amber-400/15 dark:text-amber-300"
                >
                    <ShieldCheck class="h-3.5 w-3.5" />
                    Verified Educator Access
                </span>
                <h1
                    class="text-2xl font-bold tracking-tight text-zinc-950 sm:text-3xl dark:text-white"
                >
                    Request a school workspace
                </h1>
                <p
                    class="text-sm leading-relaxed text-zinc-600 dark:text-zinc-400"
                >
                    To keep classrooms safe and prevent unauthorized admin
                    signups, our team verifies each educator and emails a
                    private setup link.
                </p>
            </div>

            <div
                v-if="props.inviteError"
                data-testid="educator-invite-error"
                class="mt-4 flex items-start gap-2 rounded-2xl border border-rose-200 bg-rose-50 px-3.5 py-2.5 text-xs font-medium text-rose-700 dark:border-rose-500/30 dark:bg-rose-500/10 dark:text-rose-300"
            >
                <AlertCircle class="mt-0.5 h-4 w-4 shrink-0" />
                <span>{{ props.inviteError }}</span>
            </div>

            <div
                v-if="props.isLoggedInStudent"
                class="mt-4 flex items-start gap-2 rounded-2xl border border-amber-200 bg-amber-50 px-3.5 py-2.5 text-xs text-amber-800 dark:border-amber-500/30 dark:bg-amber-500/10 dark:text-amber-200"
            >
                <School class="mt-0.5 h-4 w-4 shrink-0" />
                <span>
                    You're currently signed in with a student account. Use a
                    separate work or school email below to request an educator
                    workspace.
                </span>
            </div>

            <form class="mt-5 space-y-3.5" @submit.prevent="submitRequest">
                <div>
                    <label
                        for="request-name"
                        class="mb-1 block text-xs font-semibold text-zinc-700 dark:text-zinc-300"
                    >
                        Full name
                    </label>
                    <input
                        id="request-name"
                        v-model="name"
                        type="text"
                        required
                        placeholder="Prof. Maria Santos"
                        data-testid="request-name-input"
                        class="h-11 w-full rounded-2xl border border-zinc-200 bg-white px-4 text-sm text-zinc-900 outline-none focus:border-zinc-900 focus:ring-2 focus:ring-zinc-900/10 dark:border-white/10 dark:bg-zinc-950/60 dark:text-white dark:focus:border-white"
                    />
                    <p
                        v-if="fieldErrors.name"
                        class="mt-1 text-xs text-rose-600 dark:text-rose-400"
                    >
                        {{ fieldErrors.name }}
                    </p>
                </div>

                <div>
                    <label
                        for="request-email"
                        class="mb-1 block text-xs font-semibold text-zinc-700 dark:text-zinc-300"
                    >
                        Work or school email
                    </label>
                    <input
                        id="request-email"
                        v-model="email"
                        type="email"
                        required
                        placeholder="maria.santos@school.edu.ph"
                        data-testid="request-email-input"
                        class="h-11 w-full rounded-2xl border border-zinc-200 bg-white px-4 text-sm text-zinc-900 outline-none focus:border-zinc-900 focus:ring-2 focus:ring-zinc-900/10 dark:border-white/10 dark:bg-zinc-950/60 dark:text-white dark:focus:border-white"
                    />
                    <p
                        v-if="fieldErrors.email"
                        class="mt-1 text-xs text-rose-600 dark:text-rose-400"
                    >
                        {{ fieldErrors.email }}
                    </p>
                </div>

                <div>
                    <label
                        for="request-workspace"
                        class="mb-1 block text-xs font-semibold text-zinc-700 dark:text-zinc-300"
                    >
                        School or organization name
                    </label>
                    <input
                        id="request-workspace"
                        v-model="workspaceName"
                        type="text"
                        required
                        placeholder="St. Jude STEM Academy"
                        data-testid="request-workspace-input"
                        class="h-11 w-full rounded-2xl border border-zinc-200 bg-white px-4 text-sm text-zinc-900 outline-none focus:border-zinc-900 focus:ring-2 focus:ring-zinc-900/10 dark:border-white/10 dark:bg-zinc-950/60 dark:text-white dark:focus:border-white"
                    />
                    <p
                        v-if="fieldErrors.workspace_name"
                        class="mt-1 text-xs text-rose-600 dark:text-rose-400"
                    >
                        {{ fieldErrors.workspace_name }}
                    </p>
                </div>

                <div>
                    <label
                        for="request-level"
                        class="mb-1 block text-xs font-semibold text-zinc-700 dark:text-zinc-300"
                    >
                        School level
                    </label>
                    <select
                        id="request-level"
                        v-model="schoolLevel"
                        data-testid="request-level-select"
                        class="h-11 w-full rounded-2xl border border-zinc-200 bg-white px-4 text-sm text-zinc-900 outline-none focus:border-zinc-900 focus:ring-2 focus:ring-zinc-900/10 dark:border-white/10 dark:bg-zinc-950/60 dark:text-white dark:focus:border-white"
                    >
                        <option value="senior_high">Senior High School</option>
                        <option value="college">College / University</option>
                    </select>
                </div>

                <div>
                    <label
                        for="request-notes"
                        class="mb-1 block text-xs font-semibold text-zinc-700 dark:text-zinc-300"
                    >
                        Notes (optional)
                    </label>
                    <textarea
                        id="request-notes"
                        v-model="notes"
                        rows="2"
                        maxlength="500"
                        placeholder="Number of sections/students or department"
                        data-testid="request-notes-input"
                        class="w-full rounded-2xl border border-zinc-200 bg-white px-4 py-2.5 text-sm text-zinc-900 outline-none focus:border-zinc-900 focus:ring-2 focus:ring-zinc-900/10 dark:border-white/10 dark:bg-zinc-950/60 dark:text-white dark:focus:border-white"
                    />
                </div>

                <p
                    v-if="errorMessage && !Object.keys(fieldErrors).length"
                    data-testid="request-error-message"
                    class="text-xs font-medium text-rose-600 dark:text-rose-400"
                >
                    {{ errorMessage }}
                </p>

                <button
                    type="submit"
                    :disabled="submitting"
                    data-testid="request-submit-btn"
                    class="inline-flex h-11 w-full cursor-pointer items-center justify-center gap-2 rounded-full bg-zinc-950 px-5 text-sm font-semibold text-white transition hover:opacity-90 disabled:cursor-wait disabled:opacity-60 dark:bg-white dark:text-zinc-950"
                >
                    <Loader2 v-if="submitting" class="h-4 w-4 animate-spin" />
                    <span>{{
                        submitting
                            ? 'Sending request…'
                            : 'Request Educator Access'
                    }}</span>
                </button>
            </form>
        </template>
    </div>
</template>
