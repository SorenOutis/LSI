<script setup lang="ts">
import { usePage } from '@inertiajs/vue3';
import axios from 'axios';
import {
    ArrowRight,
    Check,
    GraduationCap,
    Hash,
    Loader2,
} from 'lucide-vue-next';
import { computed, nextTick, ref, watch } from 'vue';
import InputError from '@/components/InputError.vue';
import ResponsiveModal from '@/components/ResponsiveModal.vue';
import { Input } from '@/components/ui/input';

const props = withDefaults(
    defineProps<{
        show: boolean;
        stayOnPage?: boolean;
        continueLabel?: string;
    }>(),
    {
        stayOnPage: false,
        continueLabel: 'Enter Dashboard',
    },
);

const page = usePage();
const branding = computed(
    () =>
        (page.props.schoolBranding ?? {}) as {
            name?: string;
            logoUrl?: string | null;
        },
);

const logoFailed = ref(false);

const enterDashboard = () => {
    if (isEnteringDashboard.value) return;
    isEnteringDashboard.value = true;
    if (props.stayOnPage && joinedSection.value) {
        emit('joined', joinedSection.value);
        return;
    }
    window.location.href = '/dashboard';
};

// Code input state
const joinCode = ref('');
const isVerifyingCode = ref(false);
const codeError = ref('');
const joinedSection = ref<{
    id: number;
    name: string;
    already_joined: boolean;
} | null>(null);
const showSuccess = ref(false);
const isEnteringDashboard = ref(false);

const formatCodeInput = (value: string) => {
    let cleaned = value.toUpperCase().replace(/[^A-Z0-9]/g, '');
    if (cleaned.length > 4) {
        cleaned = cleaned.slice(0, 4) + '-' + cleaned.slice(4, 8);
    }
    if (cleaned.length > 9) {
        cleaned = cleaned.slice(0, 9);
    }
    return cleaned;
};

const handleCodeInput = (e: Event) => {
    const target = e.target as HTMLInputElement;
    const cursorPos = target.selectionStart ?? 0;
    const prevLength = joinCode.value.length;

    joinCode.value = formatCodeInput(joinCode.value);
    codeError.value = '';

    nextTick(() => {
        const newLength = joinCode.value.length;
        if (newLength > prevLength && cursorPos > 0) {
            target.setSelectionRange(cursorPos + 1, cursorPos + 1);
        } else {
            target.setSelectionRange(cursorPos, cursorPos);
        }
    });
};

const submitCode = async () => {
    const rawCode = joinCode.value.replace(/-/g, '');
    if (rawCode.length !== 8) {
        codeError.value = 'Enter all 8 characters of your class code.';
        return;
    }

    isVerifyingCode.value = true;
    codeError.value = '';

    try {
        const { data } = await axios.post<{
            valid: boolean;
            message?: string;
            section?: { id: number; name: string; already_joined: boolean };
        }>('/sections/join-by-code', { code: rawCode });

        if (!data.valid || !data.section) {
            codeError.value =
                data.message || 'Code not found. Check it and try again.';
            return;
        }

        joinedSection.value = data.section;
        showSuccess.value = true;

        setTimeout(
            () => {
                if (!isEnteringDashboard.value) {
                    if (props.stayOnPage && joinedSection.value) {
                        isEnteringDashboard.value = true;
                        emit('joined', joinedSection.value);
                    } else {
                        window.location.href = '/dashboard';
                    }
                }
            },
            data.section.already_joined ? 1000 : 1600,
        );
    } catch (err: unknown) {
        if (axios.isAxiosError(err) && err.response?.data?.message) {
            codeError.value = err.response.data.message;
        } else {
            codeError.value = 'Could not verify that code. Try again.';
        }
    } finally {
        isVerifyingCode.value = false;
    }
};

const emit = defineEmits<{
    close: [];
    joined: [section: { id: number; name: string; already_joined: boolean }];
}>();

const close = () => emit('close');

watch(
    () => props.show,
    (isShown) => {
        if (!isShown) {
            joinCode.value = '';
            codeError.value = '';
            joinedSection.value = null;
            showSuccess.value = false;
            isEnteringDashboard.value = false;
        }
    },
);
</script>

<template>
    <ResponsiveModal
        :open="show"
        content-class="w-[94vw] max-w-[440px] overflow-hidden rounded-3xl border border-border bg-card p-6 shadow-[0_24px_60px_-24px_rgb(0_0_0/0.35)] sm:p-8"
        @close="close"
    >
        <!-- CODE INPUT -->
        <template v-if="!showSuccess">
            <div class="px-2 sm:px-0">
                <div class="flex items-center gap-3">
                    <div
                        class="flex h-11 w-11 shrink-0 items-center justify-center overflow-hidden rounded-2xl border border-border/70 bg-muted/60"
                    >
                        <img
                            v-if="branding.logoUrl && !logoFailed"
                            :src="branding.logoUrl"
                            :alt="`${branding.name || 'LSIv2'} logo`"
                            class="h-full w-full object-contain p-2"
                            @error="logoFailed = true"
                        />
                        <GraduationCap
                            v-else
                            class="h-5 w-5 text-foreground"
                            aria-hidden="true"
                        />
                    </div>
                    <div class="min-w-0">
                        <p
                            class="text-[11px] font-semibold tracking-[0.14em] text-muted-foreground uppercase"
                        >
                            LSIv2
                        </p>
                        <h2
                            class="text-xl leading-tight font-semibold tracking-tight text-foreground sm:text-[22px]"
                        >
                            Join your class
                        </h2>
                    </div>
                </div>

                <p class="mt-3 text-sm leading-relaxed text-muted-foreground">
                    Enter the 8-character code from your instructor.
                </p>

                <div class="mt-6">
                    <div class="relative">
                        <Hash
                            class="pointer-events-none absolute top-1/2 left-4 z-10 h-4 w-4 -translate-y-1/2 text-muted-foreground/50"
                            aria-hidden="true"
                        />
                        <Input
                            v-model="joinCode"
                            placeholder="XXXX-XXXX"
                            inputmode="text"
                            autocomplete="off"
                            autocapitalize="characters"
                            spellcheck="false"
                            aria-label="Class section code"
                            class="h-13 rounded-2xl border border-border bg-background pl-11 text-center font-mono text-lg font-semibold tracking-[0.2em] uppercase shadow-none transition-colors placeholder:font-mono placeholder:text-base placeholder:tracking-[0.18em] placeholder:text-muted-foreground/45 focus-visible:border-brand focus-visible:ring-2 focus-visible:ring-brand/25 sm:text-xl"
                            maxlength="9"
                            @input="handleCodeInput"
                            @keyup.enter="submitCode"
                        />
                    </div>
                    <InputError :message="codeError" class="mt-2" />

                    <button
                        type="button"
                        :disabled="
                            joinCode.replace(/-/g, '').length !== 8 ||
                            isVerifyingCode
                        "
                        class="mt-5 flex h-12 w-full cursor-pointer items-center justify-center gap-2 rounded-2xl bg-brand text-[15px] font-semibold text-white transition-[transform,opacity] duration-150 hover:opacity-95 active:scale-[0.99] disabled:cursor-not-allowed disabled:opacity-40 sm:h-[52px]"
                        @click="submitCode"
                    >
                        <Loader2
                            v-if="isVerifyingCode"
                            class="h-4 w-4 animate-spin"
                        />
                        <span>
                            {{ isVerifyingCode ? 'Joining…' : 'Join class' }}
                        </span>
                        <ArrowRight v-if="!isVerifyingCode" class="h-4 w-4" />
                    </button>

                    <div class="mt-2.5 flex justify-center">
                        <button
                            type="button"
                            class="inline-flex h-10 cursor-pointer items-center px-3 text-sm font-medium text-muted-foreground transition-colors hover:text-foreground"
                            @click="close"
                        >
                            Skip for now
                        </button>
                    </div>
                </div>
            </div>
        </template>

        <!-- SUCCESS / ENTER DASHBOARD -->
        <template v-else-if="joinedSection">
            <div class="px-2 sm:px-0">
                <div class="flex items-center gap-3.5">
                    <div
                        class="flex h-12 w-12 shrink-0 items-center justify-center rounded-2xl"
                        :class="
                            joinedSection.already_joined
                                ? 'bg-amber-500/12 text-amber-600 dark:text-amber-400'
                                : 'bg-emerald-500/12 text-emerald-600 dark:text-emerald-400'
                        "
                    >
                        <Check class="h-6 w-6" stroke-width="2.25" />
                    </div>
                    <div class="min-w-0">
                        <p
                            class="text-[11px] font-semibold tracking-[0.14em] text-muted-foreground uppercase"
                        >
                            {{
                                joinedSection.already_joined
                                    ? 'Already enrolled'
                                    : 'Class joined'
                            }}
                        </p>
                        <h2
                            class="truncate text-xl leading-tight font-semibold tracking-tight text-foreground sm:text-[22px]"
                        >
                            {{ joinedSection.name }}
                        </h2>
                    </div>
                </div>

                <p class="mt-3 text-sm leading-relaxed text-muted-foreground">
                    <template v-if="joinedSection.already_joined">
                        You are already in this section.
                    </template>
                    <template v-else-if="stayOnPage">
                        Next up: a quick study setup so LSIv2 fits your pace.
                    </template>
                    <template v-else>
                        Your class is ready on your dashboard.
                    </template>
                </p>

                <button
                    type="button"
                    :disabled="isEnteringDashboard"
                    class="mt-6 flex h-12 w-full cursor-pointer items-center justify-center gap-2 rounded-2xl bg-brand text-[15px] font-semibold text-white transition-[transform,opacity] duration-150 hover:opacity-95 active:scale-[0.99] disabled:cursor-not-allowed disabled:opacity-40 sm:h-[52px]"
                    @click="enterDashboard"
                >
                    <Loader2
                        v-if="isEnteringDashboard"
                        class="h-4 w-4 animate-spin"
                    />
                    <span>
                        {{
                            isEnteringDashboard ? 'Continuing…' : continueLabel
                        }}
                    </span>
                    <ArrowRight v-if="!isEnteringDashboard" class="h-4 w-4" />
                </button>
            </div>
        </template>
    </ResponsiveModal>
</template>
