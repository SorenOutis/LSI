<script setup lang="ts">
import { Form, Head, router } from '@inertiajs/vue3';
import { Eye, EyeOff } from 'lucide-vue-next';
import { computed, onMounted, ref } from 'vue';
import CommunityAppBadge from '@/components/community/CommunityAppBadge.vue';
import InputError from '@/components/InputError.vue';
import ResponsiveModal from '@/components/ResponsiveModal.vue';
import SocialAuthButtons from '@/components/SocialAuthButtons.vue';
import TextLink from '@/components/TextLink.vue';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { DialogDescription, DialogTitle } from '@/components/ui/dialog';
import AnimatedInput from '@/components/ui/input/AnimatedInput.vue';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import {
    isStandaloneDisplay,
    useStandaloneDisplay,
} from '@/composables/useCommunityPwa';
import AuthCard from '@/layouts/auth/AuthCardLayout.vue';
import { withForm } from '@/lib/route-helpers';
import { login, register } from '@/routes';
import { store } from '@/routes/login';
import { request } from '@/routes/password';

type SocialProvider = {
    name: string;
    label: string;
};

const props = withDefaults(
    defineProps<{
        status?: string;
        canResetPassword: boolean;
        canRegister: boolean;
        loginEnabled: boolean;
        loginDisabledMessage: string;
        socialProviders?: SocialProvider[];
        /** "community" when opened from the installed Community Lounge PWA. */
        pwaApp?: string | null;
    }>(),
    {
        socialProviders: () => [],
        pwaApp: null,
    },
);

defineOptions({ layout: AuthCard });

const { isStandalone } = useStandaloneDisplay();

/**
 * Signing in from the installed Lounge app: brand the screen and keep the
 * ?app=community marker on the Sign up link so registration also returns
 * the student to /community.
 */
const isLoungeApp = computed(
    () => props.pwaApp === 'community' || isStandalone.value,
);
const registerHref = computed(() =>
    isLoungeApp.value ? register({ query: { app: 'community' } }) : register(),
);

// Landed on a plain /login inside the installed app (e.g. a bookmarked
// screen): reload with the Lounge marker so the server arms the post-login
// redirect back to /community. Skipped when a flash status would be lost.
onMounted(() => {
    if (
        props.pwaApp !== 'community' &&
        !props.status &&
        isStandaloneDisplay()
    ) {
        router.get(
            login.url({ query: { app: 'community' } }),
            {},
            { replace: true, preserveScroll: true },
        );
    }
});

const submitting = ref(false);
const showDisabledModal = ref(false);
const showPassword = ref(false);

const onSubmit = (event: Event) => {
    // If login is disabled, we should have already intercepted this with the button type="button"
    // or keydown listener. This is a fallback.
    if (!props.loginEnabled) {
        event.preventDefault();
        event.stopImmediatePropagation();
        showDisabledModal.value = true;
        return;
    }
    submitting.value = true;
};
</script>

<template>
    <Head title="Log in" />

    <div class="mb-6">
        <CommunityAppBadge v-if="isLoungeApp" class="mb-3" />
        <p
            v-else
            class="text-[11px] font-semibold tracking-[0.14em] text-muted-foreground uppercase"
        >
            LSIv2
        </p>
        <h1
            class="mt-1 text-2xl leading-tight font-semibold tracking-tight text-foreground"
        >
            {{ isLoungeApp ? 'Welcome to the Lounge' : 'Welcome back' }}
        </h1>
        <p class="mt-1 text-sm text-muted-foreground">
            {{
                isLoungeApp
                    ? 'Sign in to catch up with your section.'
                    : 'Sign in with your email and password.'
            }}
        </p>
    </div>

    <div
        v-if="status"
        class="mb-4 text-center text-sm font-medium text-emerald-600 dark:text-emerald-400"
    >
        {{ status }}
    </div>

    <Form
        v-bind="withForm(store).form()"
        :reset-on-success="['password']"
        v-slot="{ errors, processing }"
        class="flex flex-col gap-6"
        @submit="onSubmit"
        @error="submitting = false"
        @success="submitting = false"
    >
        <div class="grid gap-6">
            <div class="grid gap-2">
                <AnimatedInput
                    id="email"
                    type="email"
                    name="email"
                    required
                    autofocus
                    :tabindex="1"
                    autocomplete="email"
                    label="Email address"
                    @keydown.enter="
                        !loginEnabled &&
                        ($event.preventDefault(), (showDisabledModal = true))
                    "
                />
                <InputError :message="errors.email" />
            </div>

            <div class="grid gap-2">
                <div class="relative">
                    <AnimatedInput
                        id="password"
                        :type="showPassword ? 'text' : 'password'"
                        name="password"
                        required
                        :tabindex="2"
                        autocomplete="current-password"
                        label="Password"
                        @keydown.enter="
                            !loginEnabled &&
                            ($event.preventDefault(),
                            (showDisabledModal = true))
                        "
                    />
                    <button
                        type="button"
                        :aria-label="
                            showPassword ? 'Hide password' : 'Show password'
                        "
                        class="absolute right-0 bottom-2.5 text-muted-foreground/50 transition-colors hover:text-foreground"
                        @click="showPassword = !showPassword"
                    >
                        <EyeOff v-if="showPassword" class="h-4 w-4" />
                        <Eye v-else class="h-4 w-4" />
                    </button>
                </div>
                <InputError :message="errors.password" />
            </div>

            <div class="flex items-center justify-between gap-3">
                <Label
                    for="remember"
                    class="flex cursor-pointer items-center gap-2.5 text-sm font-normal text-muted-foreground"
                >
                    <Checkbox id="remember" name="remember" :tabindex="3" />
                    <span>Remember me</span>
                </Label>
                <TextLink
                    v-if="canResetPassword"
                    :href="request()"
                    class="text-xs font-medium text-muted-foreground hover:text-foreground"
                    :tabindex="5"
                >
                    Forgot password?
                </TextLink>
            </div>

            <Button
                v-if="!loginEnabled"
                type="button"
                variant="brand"
                class="mt-1 h-11 w-full cursor-not-allowed rounded-xl font-semibold opacity-60"
                :tabindex="4"
                @click="showDisabledModal = true"
                data-test="login-button-disabled"
            >
                Log in
            </Button>

            <Button
                v-else
                type="submit"
                variant="brand"
                class="mt-1 h-11 w-full rounded-xl font-semibold"
                :tabindex="4"
                :disabled="processing || submitting"
                data-test="login-button"
            >
                <Spinner v-if="processing || submitting" class="mr-2" />
                {{ processing || submitting ? 'Signing in…' : 'Log in' }}
            </Button>

            <section
                v-if="socialProviders.length"
                class="grid gap-3 border-t border-border/70 pt-5"
                aria-labelledby="social-login-heading"
            >
                <h2
                    id="social-login-heading"
                    class="text-center text-xs font-medium text-muted-foreground"
                >
                    Or continue with
                </h2>

                <SocialAuthButtons
                    :providers="socialProviders"
                    :enabled="loginEnabled"
                    action="Continue"
                    stacked
                    hide-divider
                    @blocked="showDisabledModal = true"
                />
            </section>

            <div
                v-if="canRegister"
                class="text-center text-sm text-muted-foreground"
            >
                Don't have an account?
                <TextLink :href="registerHref" :tabindex="5">Sign up</TextLink>
            </div>
        </div>
    </Form>

    <!-- Disabled Login Modal -->
    <ResponsiveModal
        :open="showDisabledModal"
        title="Login Disabled"
        :description="loginDisabledMessage"
        custom-header
        @close="showDisabledModal = false"
    >
        <template #header>
            <div
                class="mx-auto mb-4 flex h-12 w-12 items-center justify-center rounded-full bg-amber-500/10 text-amber-500"
            >
                <svg
                    xmlns="http://www.w3.org/2000/svg"
                    width="24"
                    height="24"
                    viewBox="0 0 24 24"
                    fill="none"
                    stroke="currentColor"
                    stroke-width="2"
                    stroke-linecap="round"
                    stroke-linejoin="round"
                    class="lucide lucide-alert-triangle"
                >
                    <path
                        d="m21.73 18-8-14a2 2 0 0 0-3.48 0l-8 14A2 2 0 0 0 4 21h16a2 2 0 0 0 1.73-3Z"
                    />
                    <path d="M12 9v4" />
                    <path d="M12 17h.01" />
                </svg>
            </div>
            <DialogTitle
                class="text-center text-lg font-semibold tracking-tight"
                >Login disabled</DialogTitle
            >
            <DialogDescription class="pt-2 text-center leading-relaxed">
                {{ loginDisabledMessage }}
            </DialogDescription>
        </template>
        <div class="mt-6 flex flex-col gap-3">
            <Button
                variant="outline"
                @click="showDisabledModal = false"
                class="w-full"
            >
                Close
            </Button>
        </div>
    </ResponsiveModal>
</template>
