<script setup lang="ts">
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import { useFileDialog } from '@vueuse/core';
import axios from 'axios';
import {
    ArrowDown,
    ArrowUpRight,
    BookOpen,
    Bot,
    Calendar,
    Check,
    Compass,
    Copy,
    FileText,
    History,
    Image as ImageIcon,
    Paperclip,
    Pencil,
    Plus,
    RotateCcw,
    Send,
    SlidersHorizontal,
    Square,
    ThumbsDown,
    ThumbsUp,
    Trash2,
    Trophy,
    User,
    X,
    Zap,
} from 'lucide-vue-next';
import {
    computed,
    nextTick,
    onBeforeUnmount,
    onMounted,
    ref,
    watch,
} from 'vue';
import AiActionApprovalCard from '@/components/AiActionApprovalCard.vue';
import AppLogoIcon from '@/components/AppLogoIcon.vue';
import ChatAiOrb from '@/components/ChatAiOrb.vue';
import ChatNavigation from '@/components/ChatNavigation.vue';
import ChatThoughtTrace from '@/components/ChatThoughtTrace.vue';
import MascotEmptyState from '@/components/MascotEmptyState.vue';
import MobileBottomSheet from '@/components/MobileBottomSheet.vue';
import OnboardingTour from '@/components/OnboardingTour.vue';
import ResponsiveModal from '@/components/ResponsiveModal.vue';
import { Button } from '@/components/ui/button';
import {
    Card,
    CardContent,
    CardFooter,
    CardHeader,
} from '@/components/ui/card';
import { Textarea } from '@/components/ui/textarea';
import { useMobile } from '@/composables/useMobile';
import AppLayout from '@/layouts/AppLayout.vue';
import { describeToolStep, extractResultPills } from '@/lib/chatActivity';
import type { ChatActivityStep } from '@/lib/chatActivity';
import { resolveChatError, withErrorReference } from '@/lib/chatErrors';
import { renderMarkdown } from '@/lib/markdown';
import type { TourStep } from '@/lib/onboarding';
import { dashboard } from '@/routes';
import {
    destroy as chatsDestroy,
    index as chatsIndex,
    message as chatsMessage,
    show as chatsShow,
    store as chatsStore,
    stream as chatsStream,
} from '@/routes/chats';
import type { BreadcrumbItem } from '@/types';
import type { PendingAiAction } from '@/types/aiActions';

interface ChatMessage {
    id?: number;
    role: 'user' | 'assistant';
    content: string;
    attachments?: ChatAttachment[];
    feedback?: 'up' | 'down' | null;
    feedbackNote?: string | null;
    /** True while the reply is still streaming/typing into this bubble. */
    typing?: boolean;
    /** The assistant's reasoning ("thinking") text, if the model emitted it. */
    thinking?: string;
    /** Whether the thinking collapsible is currently expanded. */
    thinkingOpen?: boolean;
    /** Persisted or live tool-step trace for this reply. */
    activitySteps?: ChatActivityStep[];
    /** Whether the unified thought & activity trace is expanded. */
    traceOpen?: boolean;
    /** Elapsed thinking time in milliseconds while active. */
    elapsedMs?: number;
    /** How long the model thought for (seconds), once the reply starts. */
    thinkingMs?: number;
    /** Internal: when the first thinking delta arrived (epoch ms). */
    thinkingStartedAt?: number;
}

interface ChatAttachment {
    name: string;
    size: number;
    mime: string;
    kind: 'image' | 'document';
    file?: File;
    url?: string;
}

interface ChatSession {
    id: number;
    title: string;
    messageCount?: number;
    messages?: ChatMessage[];
    messagePagination?: {
        hasMore: boolean;
        nextBeforeId: number | null;
    };
    updatedAt?: string | null;
    updatedAtHuman?: string;
}

const props = defineProps<{
    sessions: ChatSession[];
    sessionPagination?: {
        hasMore: boolean;
        nextCursor: string | null;
    };
    activeSession?: ChatSession | null;
}>();

const page = usePage();
const { isCoarsePointer, isMobile } = useMobile();

const composerPlaceholder = computed(() =>
    isMobile.value
        ? 'Message Echo...'
        : 'Continue the conversation, or type / for commands, @ to mention...',
);

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Dashboard', href: dashboard() },
    { title: 'Chats', href: chatsIndex().url },
];

// ─── Onboarding tour ────────────────────────────────────────────────────────
// Per user + per device (localStorage). Targets exist in both the mobile and
// desktop layouts (composer, history) — the tour spotlights whichever variant
// is visible; missing ones (e.g. suggestions on an ongoing chat) are skipped.
const chatsTourSteps: TourStep[] = [
    {
        id: 'welcome',
        title: 'Meet Echo, your AI study buddy',
        body: 'Ask about assignments, exams or your study progress — Echo knows your school context. Here’s a quick tour.',
    },
    {
        id: 'composer',
        target: 'chats-composer',
        title: 'Ask anything',
        body: 'Type your question here. You can also attach images and documents with the paperclip, or just drag files in.',
    },
    {
        id: 'suggestions',
        target: 'chats-suggestions',
        title: 'Quick starters',
        body: 'Not sure where to begin? Tap a suggestion chip to start a conversation instantly.',
    },
    {
        id: 'history',
        target: 'chats-history',
        title: 'Your chat history',
        body: 'Every conversation is saved. Jump back into a past chat, or start a fresh one with the new-chat button.',
    },
];

const headerLogoFailed = ref(false);

const branding = computed<{
    logoUrl?: string | null;
    name?: string;
    accentColor?: string;
}>(
    () =>
        (page.props.schoolBranding ?? {}) as {
            logoUrl?: string | null;
            name?: string;
            accentColor?: string;
        },
);

const brandAccentColor = computed(
    () => branding.value.accentColor || '#f59e0b',
);

const suggestions = computed<{ label: string; message: string }[]>(() => {
    const fromProps = (
        page.props.aiChat as {
            suggestions?: { label: string; message: string }[];
        }
    )?.suggestions;

    return fromProps?.length
        ? fromProps
        : [
              {
                  label: '📋 My Assignments',
                  message: 'What are my upcoming assignments?',
              },
              {
                  label: '📊 My Progress',
                  message: 'Show me my learning progress',
              },
              { label: '🏆 My Streak', message: "What's my current streak?" },
              {
                  label: '📝 Upcoming Exams',
                  message: 'What exams do I have coming up?',
              },
          ];
});

interface SuggestionMeta {
    title: string;
    description: string;
    icon: any;
    iconBg: string;
    iconColor: string;
}

const getSuggestionMeta = (chip: {
    label: string;
    message: string;
}): SuggestionMeta => {
    const raw = (chip.label + ' ' + chip.message).toLowerCase();

    if (raw.includes('assignment')) {
        return {
            title: 'My Assignments',
            description: 'Check deadlines, sections & status',
            icon: BookOpen,
            iconBg: 'bg-blue-500/10 border-blue-500/20',
            iconColor: 'text-blue-500 dark:text-blue-400',
        };
    }

    if (raw.includes('exam')) {
        return {
            title: 'Upcoming Exams',
            description: 'View schedules, dates & parts',
            icon: Calendar,
            iconBg: 'bg-amber-500/10 border-amber-500/20',
            iconColor: 'text-amber-500 dark:text-amber-400',
        };
    }

    if (raw.includes('progress') || raw.includes('score')) {
        return {
            title: 'Learning Progress',
            description: 'Check level, XP & season rank',
            icon: Trophy,
            iconBg: 'bg-emerald-500/10 border-emerald-500/20',
            iconColor: 'text-emerald-500 dark:text-emerald-400',
        };
    }

    if (raw.includes('xp') || raw.includes('streak')) {
        return {
            title: 'Daily Streak & XP',
            description: 'Check streak or claim your daily reward',
            icon: Zap,
            iconBg: 'bg-purple-500/10 border-purple-500/20',
            iconColor: 'text-purple-500 dark:text-purple-400',
        };
    }

    const cleanLabel =
        chip.label.replace(/^[\p{Emoji}\s]+/u, '').trim() || chip.label;
    return {
        title: cleanLabel,
        description: chip.message,
        icon: Compass,
        iconBg: 'bg-primary/10 border-primary/20',
        iconColor: 'text-primary',
    };
};

/* ──────────────── Local state ──────────────── */

const sessions = ref<ChatSession[]>([...(props.sessions ?? [])]);
const activeSession = ref<ChatSession | null>(
    props.activeSession ? { ...props.activeSession } : null,
);
const messages = ref<ChatMessage[]>(props.activeSession?.messages ?? []);
const sessionCursor = ref<string | null>(
    props.sessionPagination?.nextCursor ?? null,
);
const hasMoreSessions = ref(props.sessionPagination?.hasMore ?? false);
const isLoadingSessions = ref(false);
const hasOlderMessages = ref(
    props.activeSession?.messagePagination?.hasMore ?? false,
);
const nextBeforeMessageId = ref<number | null>(
    props.activeSession?.messagePagination?.nextBeforeId ?? null,
);
const isLoadingOlderMessages = ref(false);
const isPrependingHistory = ref(false);
const inputMessage = ref('');
const isLoading = ref(false);
const sessionToDelete = ref<ChatSession | null>(null);
const isCreatingSession = ref(false);
const isDeletingSession = ref(false);
const isMobileHistoryOpen = ref(false);
const aiActions = ref<PendingAiAction[]>([]);
const copiedMessageIndex = ref<number | null>(null);
let thinkingTicker: ReturnType<typeof setInterval> | null = null;

const stopThinkingTicker = () => {
    if (thinkingTicker) {
        clearInterval(thinkingTicker);
        thinkingTicker = null;
    }
};

const copyAssistantReply = async (content: string, index: number) => {
    if (!content || !navigator.clipboard) return;
    try {
        await navigator.clipboard.writeText(content);
        copiedMessageIndex.value = index;
        setTimeout(() => {
            if (copiedMessageIndex.value === index) {
                copiedMessageIndex.value = null;
            }
        }, 1500);
    } catch {
        // Ignore clipboard errors in restricted contexts.
    }
};

const regenerateReply = (assistantIndex: number) => {
    if (isLoading.value) return;
    for (let i = assistantIndex - 1; i >= 0; i--) {
        const candidate = messages.value[i];
        if (candidate?.role === 'user' && candidate.content) {
            const promptText = candidate.content;
            const editId = candidate.id;
            messages.value = messages.value.slice(0, i);
            void sendMessage(promptText, {
                editMessageId: editId,
                truncateFromIndex: i,
                regenerate: !editId,
            });
            return;
        }
    }
};

// ─── Edit & Re-Run, Feedback, Model Switcher, Style Preferences, Slash/Mentions, Artifact ───
const editingIndex = ref<number | null>(null);
const editingText = ref('');

const startEditMessage = (index: number) => {
    const msg = messages.value[index];
    if (!msg || msg.role !== 'user' || isLoading.value) return;
    editingIndex.value = index;
    editingText.value = msg.content;
};

const cancelEditMessage = () => {
    editingIndex.value = null;
    editingText.value = '';
};

const submitEditedMessage = (index: number) => {
    const msg = messages.value[index];
    const nextText = editingText.value.trim();
    if (!msg || !nextText || isLoading.value) return;
    const editId = msg.id;
    cancelEditMessage();
    messages.value = messages.value.slice(0, index);
    void sendMessage(nextText, {
        editMessageId: editId,
        truncateFromIndex: index,
    });
};

const submitFeedback = async (
    msg: ChatMessage,
    rating: 'up' | 'down' | null,
    note: string | null = null,
) => {
    if (!msg.id || !activeSession.value?.id) return;
    try {
        const response = await axios.post(
            `/api/chats/${activeSession.value.id}/messages/${msg.id}/feedback`,
            {
                feedback: rating,
                feedback_note: note,
            },
        );
        if (response.data?.data) {
            msg.feedback = response.data.data.feedback ?? null;
            msg.feedbackNote = response.data.data.feedbackNote ?? null;
        }
    } catch (error) {
        console.error('Failed to save feedback:', error);
    }
};

const isSuperAdmin = computed(() =>
    Boolean((page.props.aiChat as { isSuperAdmin?: boolean })?.isSuperAdmin),
);
const providerLabel = computed(
    () =>
        (page.props.aiChat as { providerLabel?: string })?.providerLabel ||
        'Echo',
);
const activeModelName = ref(
    (page.props.aiChat as { modelName?: string })?.modelName || '',
);
const availableModels = ref<Array<{ id: string; label: string; tier: string }>>(
    (
        page.props.aiChat as {
            availableModels?: Array<{
                id: string;
                label: string;
                tier: string;
            }>;
        }
    )?.availableModels ?? [],
);
const modelMenuOpen = ref(false);
const modelSwitching = ref(false);

const selectModel = async (modelId: string) => {
    if (!isSuperAdmin.value || modelSwitching.value || !modelId.trim()) return;
    modelSwitching.value = true;
    try {
        const response = await axios.patch('/api/chats/preferences/model', {
            model: modelId.trim(),
        });
        if (response.data?.model) {
            activeModelName.value = response.data.model;
            if (Array.isArray(response.data.availableModels)) {
                availableModels.value = response.data.availableModels;
            }
            modelMenuOpen.value = false;
        }
    } catch (error) {
        console.error('Failed to switch model:', error);
    } finally {
        modelSwitching.value = false;
    }
};

const initialPrefs = (
    page.props.aiChat as {
        preferences?: { responseStyle?: string; customInstructions?: string };
    }
)?.preferences;
const styleMenuOpen = ref(false);
const responseStyle = ref<'concise' | 'balanced' | 'detailed'>(
    (initialPrefs?.responseStyle as 'concise' | 'balanced' | 'detailed') ||
        'balanced',
);
const customInstructions = ref(initialPrefs?.customInstructions || '');
const prefsSaving = ref(false);
const prefsSavedMsg = ref<string | null>(null);
const prefsError = ref<string | null>(null);

const savePreferences = async () => {
    if (prefsSaving.value) return;
    prefsSaving.value = true;
    prefsError.value = null;
    prefsSavedMsg.value = null;
    try {
        await axios.patch('/api/chats/preferences', {
            response_style: responseStyle.value,
            custom_instructions: customInstructions.value,
        });
        prefsSavedMsg.value = 'Saved';
        setTimeout(() => {
            prefsSavedMsg.value = null;
        }, 2500);
    } catch (error: any) {
        prefsError.value =
            error?.response?.data?.message || 'Could not save preferences.';
    } finally {
        prefsSaving.value = false;
    }
};

interface ComposerMenuItem {
    key: string;
    badge: string;
    label: string;
    description?: string;
    template?: string;
    insertText?: string;
}

const SLASH_COMMANDS: ComposerMenuItem[] = [
    {
        key: 'assignments',
        badge: '/assignments',
        label: 'My Assignments',
        description: 'Check deadlines & status',
        template: 'What are my upcoming assignments?',
    },
    {
        key: 'exams',
        badge: '/exams',
        label: 'Upcoming Exams',
        description: 'View schedules & parts',
        template: 'What exams do I have coming up?',
    },
    {
        key: 'grades',
        badge: '/grades',
        label: 'My Grades',
        description: 'Review subject grades',
        template: 'Show me my recorded grades and recent exam scores.',
    },
    {
        key: 'progress',
        badge: '/progress',
        label: 'XP & Streak',
        description: 'Level, XP & streak summary',
        template: 'Show me my learning progress, XP, and current streak.',
    },
    {
        key: 'claim',
        badge: '/claim',
        label: 'Claim Daily XP',
        description: 'Claim today’s XP reward',
        template: 'Claim my daily XP reward',
    },
    {
        key: 'study',
        badge: '/study',
        label: 'Study Guide',
        description: 'Generate a structured study table',
        template: 'Create a structured study guide table in Markdown for ',
    },
];

const composerMenuOpen = ref(false);
const composerMenuMode = ref<'slash' | 'mention'>('slash');
const composerMenuItems = ref<ComposerMenuItem[]>([]);
const composerMenuIndex = ref(0);
let composerTrigger: {
    mode: 'slash' | 'mention';
    start: number;
    end: number;
} | null = null;
let mentionFetchTimer: ReturnType<typeof setTimeout> | null = null;

const closeComposerMenu = () => {
    composerMenuOpen.value = false;
    composerMenuItems.value = [];
    composerMenuIndex.value = 0;
    composerTrigger = null;
};

const handleComposerInput = (event: Event) => {
    const target = event.target as HTMLTextAreaElement | null;
    const value = inputMessage.value || '';
    const cursor =
        target && typeof target.selectionStart === 'number'
            ? target.selectionStart
            : value.length;
    const before = value.slice(0, cursor);

    const slashMatch = before.match(/(?:^|\s)(\/[a-z0-9_-]*)$/i);
    if (slashMatch) {
        const q = slashMatch[1].slice(1).toLowerCase();
        composerTrigger = {
            mode: 'slash',
            start: cursor - slashMatch[1].length,
            end: cursor,
        };
        composerMenuMode.value = 'slash';
        composerMenuItems.value = SLASH_COMMANDS.filter(
            (c) => c.key.includes(q) || c.label.toLowerCase().includes(q),
        );
        composerMenuIndex.value = 0;
        composerMenuOpen.value = composerMenuItems.value.length > 0;
        return;
    }

    const mentionMatch = before.match(/(?:^|\s)(@[^\s@"]*)$/);
    if (mentionMatch) {
        const q = mentionMatch[1].slice(1);
        composerTrigger = {
            mode: 'mention',
            start: cursor - mentionMatch[1].length,
            end: cursor,
        };
        composerMenuMode.value = 'mention';
        if (mentionFetchTimer) clearTimeout(mentionFetchTimer);
        mentionFetchTimer = setTimeout(async () => {
            try {
                const res = await axios.get('/api/chats/mentions', {
                    params: { q },
                });
                if (!composerTrigger || composerTrigger.mode !== 'mention')
                    return;
                const rows = (res.data?.data ?? []) as Array<{
                    type: string;
                    id: number;
                    label: string;
                    subtitle?: string;
                    insertText: string;
                }>;
                composerMenuItems.value = rows.map((r) => ({
                    key: `${r.type}_${r.id}`,
                    badge: `@${r.subtitle || r.type}`,
                    label: r.label,
                    insertText: r.insertText,
                }));
                composerMenuIndex.value = 0;
                composerMenuOpen.value = composerMenuItems.value.length > 0;
            } catch {
                // Ignore mention lookup failures
            }
        }, 160);
        return;
    }

    closeComposerMenu();
};

const selectComposerMenuItem = (item: ComposerMenuItem) => {
    const raw = inputMessage.value || '';
    if (composerMenuMode.value === 'slash') {
        const replacement = item.template || '';
        inputMessage.value =
            composerTrigger && composerTrigger.start > 0
                ? raw.slice(0, composerTrigger.start) +
                  replacement +
                  raw.slice(composerTrigger.end)
                : replacement;
    } else {
        const insert = `${item.insertText || `@${item.label}`} `;
        inputMessage.value = composerTrigger
            ? raw.slice(0, composerTrigger.start) +
              insert +
              raw.slice(composerTrigger.end)
            : raw + insert;
    }
    closeComposerMenu();
};

interface ChatArtifact {
    kind: 'csv' | 'table' | 'document';
    title: string;
    content: string;
    extension: 'csv' | 'md';
}

const activeArtifact = ref<ChatArtifact | null>(null);
const artifactPreviewTab = ref<'preview' | 'raw'>('preview');

const extractChatArtifact = (raw: string): ChatArtifact | null => {
    const text = (raw || '').trim();
    if (!text) return null;
    const csvMatch = text.match(/```(csv)\n([\s\S]*?)```/i);
    if (
        csvMatch &&
        csvMatch[2].split('\n').filter((l) => l.trim() !== '').length >= 3
    ) {
        return {
            kind: 'csv',
            title: 'Exported CSV Table',
            content: csvMatch[2].trim(),
            extension: 'csv',
        };
    }
    const headingMatch = text.match(/^#{1,3}\s+(.+)$/m);
    const lines = text.split('\n').filter((l) => l.trim() !== '');
    const hasTable = /^\|.+\|$/m.test(text);
    if (
        (headingMatch && (hasTable || lines.length >= 10)) ||
        lines.length >= 16
    ) {
        return {
            kind: hasTable ? 'table' : 'document',
            title: headingMatch
                ? headingMatch[1].replace(/[*_`]/g, '').trim()
                : 'Study Artifact',
            content: text,
            extension: 'md',
        };
    }
    return null;
};

const openChatArtifact = (artifact: ChatArtifact) => {
    activeArtifact.value = { ...artifact };
    artifactPreviewTab.value = 'preview';
};

const downloadArtifact = () => {
    if (!activeArtifact.value) return;
    const blob = new Blob([activeArtifact.value.content], {
        type:
            activeArtifact.value.extension === 'csv'
                ? 'text/csv;charset=utf-8;'
                : 'text/markdown;charset=utf-8;',
    });
    const url = URL.createObjectURL(blob);
    const a = document.createElement('a');
    a.href = url;
    a.download = `${activeArtifact.value.title.toLowerCase().replace(/[^a-z0-9]+/g, '-') || 'artifact'}.${activeArtifact.value.extension}`;
    document.body.appendChild(a);
    a.click();
    document.body.removeChild(a);
    URL.revokeObjectURL(url);
};

// Abort controller for the in-flight reply, so the user can stop generation.
let streamAbortController: AbortController | null = null;

const isAbortError = (error: unknown): boolean =>
    error instanceof DOMException && error.name === 'AbortError';

const stopGenerating = () => {
    streamAbortController?.abort();
    streamAbortController = null;
    isLoading.value = false;
};
const scrollContainer = ref<HTMLElement | null>(null);
const welcomeInputRef = ref<{ $el?: HTMLTextAreaElement | null } | null>(null);

// Attachment drag & drop / picker state
const attachments = ref<ChatAttachment[]>([]);
const isDragging = ref(false);
const dragDepth = ref(0);
const attachmentError = ref<string | null>(null);
let attachmentErrorTimer: ReturnType<typeof setTimeout> | null = null;

const ALLOWED_MIMES = [
    'image/png',
    'image/jpeg',
    'image/webp',
    'image/gif',
    'application/pdf',
    'text/plain',
    'text/csv',
    'text/markdown',
    'text/html',
    'application/msword',
    'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
    'application/vnd.ms-excel',
    'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
    'application/vnd.ms-powerpoint',
    'application/vnd.openxmlformats-officedocument.presentationml.presentation',
];
const MAX_ATTACHMENTS = 4;
const MAX_ATTACHMENT_BYTES = 5 * 1024 * 1024;
const MAX_MESSAGE_CHARACTERS = 8000;

const aiChatEnabled = computed(
    () => (page.props.aiChat as { enabled?: boolean })?.enabled !== false,
);
const maintenanceMessage = computed(
    () =>
        (page.props.aiChat as { maintenanceMessage?: string })
            ?.maintenanceMessage ||
        'Echo is currently under maintenance. Please try again later.',
);
const isAdmin = computed(() =>
    Boolean((page.props.aiChat as { isAdmin?: boolean })?.isAdmin),
);

const loadAiActions = async (sessionId = activeSession.value?.id) => {
    if (!isAdmin.value || !sessionId) {
        aiActions.value = [];
        return;
    }

    try {
        const response = await axios.get('/api/ai-actions', {
            params: { session_id: sessionId },
        });
        aiActions.value = (response.data.data ?? []) as PendingAiAction[];
    } catch (error) {
        console.error('Failed to load AI approval actions:', error);
    }
};

const updateAiAction = (updated: PendingAiAction) => {
    const index = aiActions.value.findIndex(
        (action) => action.id === updated.id,
    );
    if (index === -1) {
        aiActions.value.unshift(updated);
    } else {
        aiActions.value.splice(index, 1, updated);
    }
};

const showSuggestions = computed(() => {
    if (messages.value.length === 0) return true;
    return !messages.value.some((m) => m.role === 'user');
});

const currentTitle = computed(() => activeSession.value?.title || 'New chat');

// True whenever the welcome view should be shown — either no conversation is
// open yet (the Chats index) or the open conversation has no messages.
const isNewChat = computed(() => messages.value.length === 0);

const firstName = computed(() => {
    const user = page.props.auth.user;
    if (user?.first_name) return user.first_name;
    const fallback = user?.name?.trim().split(/\s+/)[0];
    return fallback || '';
});

const timeGreeting = computed(() => {
    const hour = new Date().getHours();
    if (hour >= 5 && hour < 12) return 'Good morning';
    if (hour >= 12 && hour < 17) return 'Good afternoon';
    return 'Good evening';
});

const greetingLine = computed(() =>
    firstName.value
        ? `${timeGreeting.value}, ${firstName.value}`
        : timeGreeting.value,
);

const activeSubtitle = computed(() => {
    if (isAdmin.value) return 'Teacher mode — workspace tools enabled';
    return 'Your intelligent companion';
});

/* ──────────────── Chat actions ──────────────── */

const isNearBottom = ref(true);

const getScrollElement = (): HTMLElement | null => {
    const container = scrollContainer.value as
        | (HTMLElement & { $el?: HTMLElement })
        | null;

    return container?.$el || container || null;
};

const handleScroll = () => {
    const el = getScrollElement();
    if (!el) return;
    isNearBottom.value = el.scrollHeight - el.scrollTop - el.clientHeight < 96;
};

const scrollToBottom = async (options: { smooth?: boolean } = {}) => {
    await nextTick();
    const el = getScrollElement();
    if (!el) return;

    const applyScroll = () => {
        if (options.smooth && typeof el.scrollTo === 'function') {
            el.scrollTo({ top: el.scrollHeight, behavior: 'smooth' });
        } else {
            el.scrollTop = el.scrollHeight;
        }
        isNearBottom.value = true;
    };

    applyScroll();

    if (!options.smooth && typeof window !== 'undefined') {
        window.requestAnimationFrame(() => {
            el.scrollTop = el.scrollHeight;
            isNearBottom.value = true;
        });
    }
};

watch(
    [() => messages.value.length, () => messages.value.at(-1)?.content],
    () => {
        if (!isPrependingHistory.value) {
            void scrollToBottom();
        }
    },
);

watch(
    () => props.activeSession,
    (nextSession) => {
        activeSession.value = nextSession ? { ...nextSession } : null;
        messages.value = nextSession?.messages ? [...nextSession.messages] : [];
        hasOlderMessages.value =
            nextSession?.messagePagination?.hasMore ?? false;
        nextBeforeMessageId.value =
            nextSession?.messagePagination?.nextBeforeId ?? null;
        isMobileHistoryOpen.value = false;
        isNearBottom.value = true;

        if (messages.value.length > 0) {
            void scrollToBottom();
        }
    },
);

// Focus the centered input whenever a brand-new chat opens so the user can
// start typing immediately — except on touch devices (coarse pointer), where
// auto-focus would pop open the on-screen keyboard as soon as the chat is
// created. Coarse pointer covers phones in any orientation (landscape phones
// are wider than the 640px mobile breakpoint) plus tablets.
watch(
    isNewChat,
    async (newChat) => {
        if (!newChat || !aiChatEnabled.value) return;
        await nextTick();
        if (isCoarsePointer.value) return;
        welcomeInputRef.value?.$el?.focus();
    },
    { immediate: true },
);

const buildInitialTraceSteps = (
    userAttachments: ChatAttachment[] = [],
): ChatActivityStep[] => {
    const steps: ChatActivityStep[] = [
        {
            id: 'profile',
            icon: 'users',
            label: isAdmin.value
                ? 'Reading workspace context'
                : 'Reading your study profile',
            status: 'completed',
            pills: firstName.value
                ? [
                      {
                          dot: 'violet',
                          code: isAdmin.value ? 'AD' : 'STU',
                          label: firstName.value,
                          tag: 'you',
                      },
                  ]
                : [],
        },
    ];

    userAttachments.forEach((att, idx) => {
        steps.push({
            id: `att_${idx}`,
            icon: att.kind === 'image' ? 'image' : 'file-text',
            label:
                att.kind === 'image'
                    ? `Placing ${att.name}`
                    : `Reading ${att.name}`,
            status: 'completed',
        });
    });

    steps.push({
        id: 'analyze',
        icon: 'sparkles',
        label: 'Thinking through your request',
        status: 'running',
    });

    return steps;
};

const hasTraceForMessage = (msg: ChatMessage): boolean =>
    Boolean(
        msg.typing ||
        msg.thinking ||
        msg.thinkingMs ||
        (msg.activitySteps && msg.activitySteps.length > 0),
    );

const typeMessage = async (
    fullText: string,
    index?: number,
    signal?: AbortSignal,
) => {
    const messageIndex =
        index ??
        messages.value.push({
            role: 'assistant',
            content: '',
            typing: true,
            thinkingOpen: false,
        }) - 1;

    let currentText = '';
    const speed = 8;

    for (let i = 0; i < fullText.length; i++) {
        if (signal?.aborted) {
            break;
        }
        currentText += fullText[i];
        messages.value[messageIndex].content = currentText;
        await new Promise((resolve) => setTimeout(resolve, speed));
        scrollToBottom();
    }

    messages.value[messageIndex].typing = false;
};

const updateSessionInList = (session: ChatSession) => {
    const enriched: ChatSession = {
        ...session,
        messageCount: session.messages?.length ?? session.messageCount,
        updatedAtHuman: 'Now',
    };

    const index = sessions.value.findIndex((s) => s.id === session.id);

    if (index !== -1) {
        sessions.value.splice(index, 1);
    }

    sessions.value.unshift(enriched);
};

const useSuggestion = (suggestion: string) => {
    if (!aiChatEnabled.value) return;
    inputMessage.value = suggestion;
    sendMessage();
};

const handleComposerKeydown = (event: KeyboardEvent) => {
    if (!aiChatEnabled.value) return;
    if (composerMenuOpen.value && composerMenuItems.value.length > 0) {
        if (event.key === 'ArrowDown') {
            event.preventDefault();
            composerMenuIndex.value =
                (composerMenuIndex.value + 1) % composerMenuItems.value.length;
            return;
        }
        if (event.key === 'ArrowUp') {
            event.preventDefault();
            composerMenuIndex.value =
                (composerMenuIndex.value - 1 + composerMenuItems.value.length) %
                composerMenuItems.value.length;
            return;
        }
        if (event.key === 'Tab' || (event.key === 'Enter' && !event.shiftKey)) {
            event.preventDefault();
            const chosen =
                composerMenuItems.value[composerMenuIndex.value] ||
                composerMenuItems.value[0];
            if (chosen) selectComposerMenuItem(chosen);
            return;
        }
        if (event.key === 'Escape') {
            event.preventDefault();
            closeComposerMenu();
            return;
        }
    }
    if (event.key === 'Enter' && !event.shiftKey) {
        event.preventDefault();
        sendMessage();
    }
};

/* ──────────────── Attachment helpers ──────────────── */

const formatFileSize = (bytes: number): string => {
    if (bytes < 1024) return `${bytes} B`;
    if (bytes < 1024 * 1024) return `${Math.round(bytes / 1024)} KB`;
    return `${(bytes / (1024 * 1024)).toFixed(1)} MB`;
};

const isImageMime = (mime: string): boolean => mime.startsWith('image/');

const showAttachmentError = (message: string) => {
    attachmentError.value = message;
    if (attachmentErrorTimer) clearTimeout(attachmentErrorTimer);
    attachmentErrorTimer = setTimeout(() => {
        attachmentError.value = null;
    }, 4000);
};

const addFiles = (fileList: FileList | File[] | null) => {
    if (!aiChatEnabled.value || !fileList) return;

    const files = Array.from(fileList);
    if (files.length === 0) return;

    const remaining = MAX_ATTACHMENTS - attachments.value.length;
    if (remaining <= 0) {
        showAttachmentError(
            `You can attach up to ${MAX_ATTACHMENTS} files at once.`,
        );
        return;
    }

    const accepted: ChatAttachment[] = [];
    let rejected = 0;

    for (const file of files) {
        if (accepted.length >= remaining) break;

        if (!ALLOWED_MIMES.includes(file.type)) {
            rejected++;
            continue;
        }

        if (file.size > MAX_ATTACHMENT_BYTES) {
            rejected++;
            continue;
        }

        accepted.push({
            name: file.name,
            size: file.size,
            mime: file.type,
            kind: isImageMime(file.type) ? 'image' : 'document',
            file,
            url: isImageMime(file.type) ? URL.createObjectURL(file) : undefined,
        });
    }

    if (rejected > 0) {
        showAttachmentError(
            'Some files were skipped — images and documents up to 5 MB each.',
        );
    }

    if (accepted.length > 0) {
        attachments.value.push(...accepted);
    }
};

const removeAttachment = (index: number) => {
    const removed = attachments.value[index];
    if (removed?.url && removed?.file) {
        URL.revokeObjectURL(removed.url);
    }
    attachments.value.splice(index, 1);
};

const { open: openFileDialog, onChange: onFilesChanged } = useFileDialog({
    accept: ALLOWED_MIMES.join(','),
    multiple: true,
});

onFilesChanged((files) => addFiles(files));

// Drag & drop state (depth counter handles nested dragenter/leave events)
const onDragEnter = (event: DragEvent) => {
    if (!aiChatEnabled.value || !event.dataTransfer?.types.includes('Files'))
        return;
    event.preventDefault();
    dragDepth.value++;
    isDragging.value = true;
};

const onDragOver = (event: DragEvent) => {
    if (!aiChatEnabled.value || !event.dataTransfer?.types.includes('Files'))
        return;
    event.preventDefault();
    if (event.dataTransfer) event.dataTransfer.dropEffect = 'copy';
};

const onDragLeave = (event: DragEvent) => {
    event.preventDefault();
    dragDepth.value = Math.max(0, dragDepth.value - 1);
    if (dragDepth.value === 0) isDragging.value = false;
};

const onDrop = (event: DragEvent) => {
    if (!aiChatEnabled.value) return;
    event.preventDefault();
    dragDepth.value = 0;
    isDragging.value = false;
    addFiles(event.dataTransfer?.files ?? null);
};

/* ──────────────── Streaming helpers ──────────────── */

const getXsrfToken = (): string | null => {
    const match = document.cookie.match(/(?:^|;\s*)XSRF-TOKEN=([^;]*)/);
    return match ? decodeURIComponent(match[1]) : null;
};

const normalizeMessages = (incoming: ChatMessage[]): ChatMessage[] => {
    return incoming.map((msg) => {
        const rawSteps = Array.isArray(msg.activitySteps)
            ? msg.activitySteps
            : [];
        const hasToolSteps = rawSteps.length > 0;
        const hasSavedTrace =
            msg.role === 'assistant' &&
            (hasToolSteps || Boolean(msg.thinking) || Boolean(msg.thinkingMs));
        const resolvedSteps: ChatActivityStep[] = hasToolSteps
            ? rawSteps
            : hasSavedTrace
              ? [
                    {
                        id: 'profile',
                        icon: 'users',
                        label: isAdmin.value
                            ? 'Reading workspace context'
                            : 'Reading your study profile',
                        status: 'completed',
                        pills: firstName.value
                            ? [
                                  {
                                      dot: 'violet',
                                      code: isAdmin.value ? 'AD' : 'STU',
                                      label: firstName.value,
                                      tag: 'you',
                                  },
                              ]
                            : [],
                    },
                    {
                        id: 'finish',
                        icon: 'sparkles',
                        label: 'Adding the finishing touches',
                        status: 'completed',
                    },
                ]
              : [];

        return {
            ...msg,
            attachments: Array.isArray(msg.attachments)
                ? msg.attachments.map((att) => ({
                      name: att.name,
                      size: att.size,
                      mime: att.mime,
                      kind: att.kind === 'image' ? 'image' : 'document',
                  }))
                : undefined,
            thinking: msg.thinking || undefined,
            activitySteps: resolvedSteps,
            thinkingMs: msg.thinkingMs ?? (hasSavedTrace ? 1 : undefined),
            thinkingOpen: false,
            traceOpen: hasToolSteps || Boolean(msg.thinking),
        };
    });
};

const loadOlderSessions = async () => {
    if (!hasMoreSessions.value || isLoadingSessions.value) return;

    isLoadingSessions.value = true;
    try {
        const response = await axios.get('/api/chats', {
            params: { cursor: sessionCursor.value },
        });
        const incoming = (response.data.data ?? []) as ChatSession[];
        const known = new Set(sessions.value.map((session) => session.id));
        sessions.value.push(
            ...incoming.filter((session) => !known.has(session.id)),
        );
        sessionCursor.value = response.data.meta?.nextCursor ?? null;
        hasMoreSessions.value = Boolean(response.data.meta?.hasMore);
    } catch (error) {
        console.error('Failed to load older chats:', error);
    } finally {
        isLoadingSessions.value = false;
    }
};

const loadOlderMessages = async () => {
    if (
        !activeSession.value ||
        !hasOlderMessages.value ||
        !nextBeforeMessageId.value ||
        isLoadingOlderMessages.value
    ) {
        return;
    }

    const container = scrollContainer.value as
        | (HTMLElement & { $el?: HTMLElement })
        | null;
    const element = container?.$el || container;
    const previousHeight = element?.scrollHeight ?? 0;

    isLoadingOlderMessages.value = true;
    isPrependingHistory.value = true;
    try {
        const response = await axios.get(
            `/api/chats/${activeSession.value.id}/messages`,
            { params: { before_id: nextBeforeMessageId.value } },
        );
        const incoming = normalizeMessages(response.data.data ?? []);
        const known = new Set(messages.value.map((message) => message.id));
        messages.value.unshift(
            ...incoming.filter(
                (message) => message.id === undefined || !known.has(message.id),
            ),
        );
        hasOlderMessages.value = Boolean(response.data.meta?.hasMore);
        nextBeforeMessageId.value = response.data.meta?.nextBeforeId ?? null;

        await nextTick();
        if (element) {
            element.scrollTop += element.scrollHeight - previousHeight;
        }
    } catch (error) {
        console.error('Failed to load earlier messages:', error);
    } finally {
        isPrependingHistory.value = false;
        isLoadingOlderMessages.value = false;
    }
};

const sendMessageNonStreaming = async (userMessage: string) => {
    const messageIndex =
        messages.value.push({
            role: 'assistant',
            content: '',
            typing: true,
            thinkingOpen: false,
        }) - 1;

    const controller = new AbortController();
    streamAbortController = controller;

    try {
        const response = await axios.post(
            chatsMessage({ session: String(activeSession.value!.id) }).url,
            {
                message: userMessage,
            },
            { signal: controller.signal },
        );

        const aiResponse = response.data.response as string;
        await typeMessage(aiResponse, messageIndex, controller.signal);

        if (controller.signal.aborted) {
            // User stopped the reply — keep the partial text as-is.
            return;
        }

        const updatedSession = response.data.session as ChatSession;
        if (updatedSession) {
            activeSession.value = { ...updatedSession };
            messages.value = normalizeMessages(updatedSession.messages ?? []);
            hasOlderMessages.value = Boolean(
                updatedSession.messagePagination?.hasMore,
            );
            nextBeforeMessageId.value =
                updatedSession.messagePagination?.nextBeforeId ?? null;
            updateSessionInList(updatedSession);
        }
    } catch (error) {
        const aborted =
            isAbortError(error) ||
            (error as { code?: string })?.code === 'ERR_CANCELED';

        if (aborted) {
            // User pressed stop — keep whatever typed so far (or drop the
            // placeholder if nothing arrived yet).
            const content = messages.value[messageIndex].content;
            if (!content) {
                messages.value.splice(messageIndex, 1);
            } else {
                messages.value[messageIndex].typing = false;
            }
            return;
        }

        messages.value.splice(messageIndex, 1);
        const resolved = resolveChatError(error);
        console.error('Chat error:', {
            reference: resolved.reference,
            detail: resolved.detail,
            cause: resolved.cause,
        });
        await typeMessage(
            withErrorReference(resolved.message, resolved.reference),
            undefined,
            controller.signal,
        );
    } finally {
        isLoading.value = false;
        if (streamAbortController === controller) {
            streamAbortController = null;
        }
    }
};

const streamMessage = async (
    userMessage: string,
    sessionIdValue: number | string,
    userAttachments: ChatAttachment[],
    branchOptions: {
        editMessageId?: number;
        truncateFromIndex?: number;
        regenerate?: boolean;
    } = {},
) => {
    // Show Echo's quiet Thinking trace up front so the reply streams cleanly
    // into an open-canvas turn underneath.
    const startedAt = Date.now();
    const assistantIndex =
        messages.value.push({
            role: 'assistant',
            content: '',
            typing: true,
            thinkingOpen: false,
            traceOpen: true,
            elapsedMs: 100,
            thinkingStartedAt: startedAt,
            activitySteps: buildInitialTraceSteps(userAttachments),
        }) - 1;

    stopThinkingTicker();
    thinkingTicker = setInterval(() => {
        const target = messages.value[assistantIndex];
        if (target && target.typing && !target.content) {
            target.elapsedMs = Math.max(
                100,
                Date.now() - (target.thinkingStartedAt || startedAt),
            );
        }
    }, 100);

    const controller = new AbortController();
    streamAbortController = controller;

    try {
        const formData = new FormData();
        formData.append('message', userMessage);
        if (branchOptions.editMessageId) {
            formData.append(
                'edit_message_id',
                String(branchOptions.editMessageId),
            );
        }
        if (branchOptions.truncateFromIndex !== undefined) {
            formData.append(
                'truncate_from_index',
                String(branchOptions.truncateFromIndex),
            );
        }
        if (branchOptions.regenerate) {
            formData.append('regenerate', '1');
        }
        for (const attachment of userAttachments) {
            if (attachment.file) {
                formData.append(
                    'attachments[]',
                    attachment.file,
                    attachment.name,
                );
            }
        }

        const headers: HeadersInit = {};
        const xsrf = getXsrfToken();
        if (xsrf) headers['X-XSRF-TOKEN'] = xsrf;

        const response = await fetch(
            chatsStream({ session: String(sessionIdValue) }).url,
            {
                method: 'POST',
                headers,
                body: formData,
                credentials: 'same-origin',
                signal: controller.signal,
            },
        );

        if (!response.ok) {
            let streamErrorData: unknown;
            try {
                streamErrorData = await response.json();
            } catch {
                // Non-JSON error body — fall through with undefined data.
            }
            const streamError = new Error(
                `Stream request failed with status ${response.status}`,
            ) as Error & { response?: { status: number; data?: unknown } };
            streamError.response = {
                status: response.status,
                data: streamErrorData,
            };
            throw streamError;
        }

        const contentType = response.headers.get('content-type') ?? '';
        if (!contentType.includes('text/event-stream')) {
            throw new Error('Streaming is not available right now.');
        }

        const reader = response.body?.getReader();
        if (!reader) {
            throw new Error('Streaming is not supported by this browser.');
        }

        const decoder = new TextDecoder();
        let buffer = '';
        let assistantText = '';
        let rafPending = false;

        const flushDeltaRender = () => {
            rafPending = false;
            const target = messages.value[assistantIndex];
            if (target) {
                target.content = assistantText;
                void scrollToBottom();
            }
        };

        const scheduleDeltaRender = () => {
            if (typeof requestAnimationFrame !== 'function') {
                flushDeltaRender();
                return;
            }
            if (rafPending) return;
            rafPending = true;
            requestAnimationFrame(flushDeltaRender);
        };

        try {
            let streamDone = false;

            while (!streamDone) {
                const { done, value } = await reader.read();
                if (done) break;

                buffer += decoder.decode(value, { stream: true });

                let boundary;
                while ((boundary = buffer.indexOf('\n\n')) !== -1) {
                    const chunk = buffer.slice(0, boundary);
                    buffer = buffer.slice(boundary + 2);

                    const line = chunk
                        .split('\n')
                        .find((l) => l.startsWith('data: '));

                    if (!line) continue;

                    const payload = line.slice(6);
                    if (payload === '[DONE]') {
                        streamDone = true;
                        break;
                    }

                    try {
                        const event = JSON.parse(payload);
                        const target = messages.value[assistantIndex];

                        if (event.type === 'tool_call') {
                            const steps = target.activitySteps ?? [];
                            const filtered = steps.filter(
                                (s) => s.id !== 'analyze',
                            );
                            filtered.forEach((s) => {
                                if (s.status === 'running') {
                                    s.status = 'completed';
                                }
                            });
                            const toolName = String(
                                event.tool_name || 'assistant_tool',
                            );
                            const described = describeToolStep(
                                toolName,
                                event.arguments,
                            );
                            filtered.push({
                                id:
                                    String(event.tool_id || '') ||
                                    `${toolName}_${Date.now()}`,
                                tool: toolName,
                                icon: described.icon,
                                label: described.label,
                                badge: described.badge,
                                status: 'running',
                                pills: described.pills,
                            });
                            target.activitySteps = filtered;
                            target.traceOpen = true;
                            scrollToBottom();
                        } else if (event.type === 'tool_result') {
                            const steps = target.activitySteps ?? [];
                            const toolName = String(event.tool_name || '');
                            const step =
                                [...steps]
                                    .reverse()
                                    .find(
                                        (s) =>
                                            s.tool === toolName &&
                                            s.status === 'running',
                                    ) ??
                                steps.find((s) => s.status === 'running');
                            if (step) {
                                step.status =
                                    event.successful === false
                                        ? 'failed'
                                        : 'completed';
                                const resultPills = extractResultPills(
                                    toolName,
                                    typeof event.result === 'string'
                                        ? event.result
                                        : '',
                                );
                                if (resultPills.length > 0) {
                                    step.pills = [
                                        ...(step.pills ?? []),
                                        ...resultPills,
                                    ].slice(0, 4);
                                }
                            }
                            scrollToBottom();
                        } else if (
                            event.type === 'reasoning_delta' &&
                            event.delta
                        ) {
                            if (!target.thinking) {
                                target.thinking = '';
                                target.thinkingOpen = true;
                                target.traceOpen = true;
                                target.thinkingStartedAt =
                                    target.thinkingStartedAt ?? Date.now();
                            }
                            target.thinking += event.delta;
                            scrollToBottom();
                        } else if (event.type === 'text_delta' && event.delta) {
                            if (
                                target.thinkingStartedAt &&
                                !target.thinkingMs
                            ) {
                                target.thinkingMs = Math.max(
                                    1,
                                    Math.round(
                                        (Date.now() -
                                            target.thinkingStartedAt) /
                                            1000,
                                    ),
                                );
                                target.thinkingOpen = false;
                            }
                            if (target.activitySteps) {
                                const hadTools = target.activitySteps.some(
                                    (s) => Boolean(s.tool),
                                );
                                target.activitySteps.forEach((s) => {
                                    if (s.status === 'running') {
                                        s.status = 'completed';
                                    }
                                });
                                if (
                                    hadTools &&
                                    !target.activitySteps.some(
                                        (s) => s.id === 'finish',
                                    )
                                ) {
                                    target.activitySteps.push({
                                        id: 'finish',
                                        icon: 'sparkles',
                                        label: 'Adding the finishing touches',
                                        status: 'completed',
                                    });
                                }
                            }
                            stopThinkingTicker();
                            assistantText += event.delta;
                            scheduleDeltaRender();
                        } else if (event.type === 'session_meta') {
                            if (event.title && activeSession.value) {
                                activeSession.value.title = event.title;
                                const sRow = sessions.value.find(
                                    (s) => s.id === activeSession.value?.id,
                                );
                                if (sRow) sRow.title = event.title;
                            }
                            const uMsg = messages.value[assistantIndex - 1];
                            if (
                                event.user_message_id &&
                                uMsg?.role === 'user'
                            ) {
                                uMsg.id = event.user_message_id;
                            }
                            if (event.assistant_message_id && target) {
                                target.id = event.assistant_message_id;
                            }
                        }
                    } catch {
                        // Ignore malformed frames.
                    }
                }
            }
        } finally {
            flushDeltaRender();
            reader.releaseLock();
        }

        if (!assistantText) {
            // The stream ended without any content. Instead of silently
            // removing the placeholder (which made Echo's reply appear to
            // never arrive), type a soft error into the same bubble.
            await typeMessage(
                'Sorry, something went wrong. Please try again in a moment.',
                assistantIndex,
            );
        } else {
            const target = messages.value[assistantIndex];
            target.typing = false;
            target.thinkingMs =
                target.thinkingMs ??
                Math.max(
                    1,
                    Math.round(
                        (Date.now() - (target.thinkingStartedAt || startedAt)) /
                            1000,
                    ),
                );
            const hasRealSteps =
                (target.activitySteps?.some(
                    (s) => Boolean(s.tool) || s.id.startsWith('att_'),
                ) ??
                    false) ||
                Boolean(target.thinking);
            if (!hasRealSteps) {
                const baseSteps = (target.activitySteps ?? []).filter(
                    (s) => s.id !== 'analyze',
                );
                baseSteps.forEach((s) => {
                    s.status = 'completed';
                });
                baseSteps.push({
                    id: 'finish',
                    icon: 'sparkles',
                    label: 'Adding the finishing touches',
                    status: 'completed',
                });
                target.activitySteps = baseSteps;
                target.traceOpen = false;
            }
        }

        return assistantText;
    } catch (error) {
        if (isAbortError(error)) {
            // User pressed stop — keep whatever streamed so far (or drop the
            // placeholder if neither answer nor thinking arrived yet).
            const target = messages.value[assistantIndex];
            if (!target.content && !target.thinking) {
                messages.value.splice(assistantIndex, 1);
            } else {
                target.typing = false;
            }
            return target.content;
        }
        // Remove the placeholder bubble so the non-streaming fallback can
        // present the reply cleanly instead of leaving an empty bubble stuck.
        messages.value.splice(assistantIndex, 1);
        throw error;
    } finally {
        stopThinkingTicker();
        if (streamAbortController === controller) {
            streamAbortController = null;
        }
    }
};

const truncateTitle = (text: string, length = 60): string =>
    text.length > length ? `${text.slice(0, length).trimEnd()}…` : text;

const sendMessage = async (
    explicitText?: string,
    branchOptions: {
        editMessageId?: number;
        truncateFromIndex?: number;
        regenerate?: boolean;
    } = {},
) => {
    closeComposerMenu();
    if (explicitText !== undefined) {
        inputMessage.value = explicitText;
    }
    if (!aiChatEnabled.value || !inputMessage.value.trim() || isLoading.value)
        return;
    // Claim the loading state up front — session creation below is async, and
    // without this a quick double-Enter could create two sessions.
    isLoading.value = true;

    // Sending from the welcome view with no open conversation — create the
    // persisted session first so the first message lands somewhere.
    if (!activeSession.value) {
        try {
            const response = await axios.post(chatsStore().url);
            const created = response.data.session as { id: number };
            activeSession.value = {
                id: created.id,
                title: 'New chat',
                messages: [],
            };
        } catch (error) {
            console.error('Failed to create a new chat:', error);
            isLoading.value = false;
            return;
        }
    }

    const userMessage = inputMessage.value.trim();
    const sessionId = activeSession.value.id;
    const userAttachments = [...attachments.value];

    // Mirror the server's auto-titling (first user message) so the header and
    // sidebar reflect the real title immediately instead of "New chat".
    if (
        !activeSession.value.title ||
        activeSession.value.title === 'New chat'
    ) {
        activeSession.value = {
            ...activeSession.value,
            title: truncateTitle(userMessage),
        };
        updateSessionInList({
            ...activeSession.value,
            messages: [
                ...messages.value,
                { role: 'user', content: userMessage },
            ],
        });
    }

    messages.value.push({
        role: 'user',
        content: userMessage,
        attachments: userAttachments.length > 0 ? userAttachments : undefined,
    });
    inputMessage.value = '';
    attachments.value = [];
    await scrollToBottom();

    try {
        // Try streaming first; fall back to the classic JSON endpoint.
        await streamMessage(
            userMessage,
            sessionId,
            userAttachments,
            branchOptions,
        );
    } catch (error) {
        const resolved = resolveChatError(error);
        console.warn('Streaming failed, falling back to non-streaming:', {
            reference: resolved.reference,
            detail: resolved.detail,
            cause: resolved.cause,
        });
        await sendMessageNonStreaming(userMessage);
    } finally {
        isLoading.value = false;
        await loadAiActions(sessionId);
        await scrollToBottom();
    }
};

const createNewChat = async () => {
    if (!aiChatEnabled.value || isLoading.value || isCreatingSession.value)
        return;

    isCreatingSession.value = true;

    try {
        const response = await axios.post(chatsStore().url);
        const sessionId = (response.data.session as { id: number }).id;
        router.visit(chatsShow({ session: String(sessionId) }).url, {
            preserveScroll: true,
        });
    } catch (error) {
        console.error('Failed to create a new chat:', error);
    } finally {
        isCreatingSession.value = false;
    }
};

const openDeleteModal = (session: ChatSession) => {
    sessionToDelete.value = session;
};

const confirmDelete = async () => {
    if (!sessionToDelete.value || isDeletingSession.value) return;

    const target = sessionToDelete.value;
    const wasActive = activeSession.value?.id === target.id;
    isDeletingSession.value = true;

    try {
        await axios.delete(chatsDestroy({ session: String(target.id) }).url);

        sessions.value = sessions.value.filter((s) => s.id !== target.id);
        sessionToDelete.value = null;

        if (wasActive) {
            router.visit(chatsIndex().url, { preserveScroll: true });
        }
    } catch (error) {
        console.error('Failed to delete chat:', error);
    } finally {
        isDeletingSession.value = false;
    }
};

/* ──────────────── Lifecycle ──────────────── */

onMounted(() => {
    if (typeof window !== 'undefined') {
        const params = new URLSearchParams(window.location.search);
        const prefill = params.get('prompt');

        if (prefill && prefill.trim() !== '') {
            activeSession.value = null;
            messages.value = [];
            inputMessage.value = prefill.trim();
            params.delete('prompt');
            const nextQuery = params.toString();
            window.history.replaceState(
                {},
                '',
                window.location.pathname + (nextQuery ? `?${nextQuery}` : ''),
            );
        }
    }

    if (messages.value.length > 0) {
        void scrollToBottom();
    }
    loadAiActions();
});

watch(
    () => activeSession.value?.id,
    (sessionId) => loadAiActions(sessionId),
);

onBeforeUnmount(() => {
    stopThinkingTicker();
    if (attachmentErrorTimer) clearTimeout(attachmentErrorTimer);
    attachments.value.forEach((att) => {
        if (att.url) URL.revokeObjectURL(att.url);
    });
});
</script>

<template>
    <Head title="Chats" />
    <AppLayout :breadcrumbs="breadcrumbs">
        <template #chat-navigation>
            <ChatNavigation
                data-tour="chats-history"
                :sessions="sessions"
                :active-session-id="activeSession?.id"
                :creating="isCreatingSession || !aiChatEnabled"
                :has-more="hasMoreSessions"
                :loading-more="isLoadingSessions"
                @create="createNewChat"
                @delete="openDeleteModal"
                @load-more="loadOlderSessions"
            />
        </template>

        <div
            class="mobile-ui-page flex h-[calc(100dvh-9.25rem-env(safe-area-inset-bottom,0px))] min-h-0 w-full md:h-[calc(100dvh-6.5rem)]"
        >
            <!-- ─── Chat Pane ─── -->
            <Card
                data-testid="chat-workspace"
                data-lenis-prevent
                class="relative min-h-0 min-w-0 flex-1 flex-col gap-0 overflow-hidden rounded-none border-0 bg-[#fafafa] py-0 shadow-none md:rounded-[24px] md:border md:border-border/80 dark:bg-[#111113] dark:md:border-white/[0.08]"
                :style="{ '--school-accent': brandAccentColor }"
                @dragenter="onDragEnter"
                @dragover="onDragOver"
                @dragleave="onDragLeave"
                @drop="onDrop"
            >
                <!-- Drop overlay shown while dragging files over the chat -->
                <transition
                    enter-active-class="transition duration-200 ease-out"
                    enter-from-class="opacity-0"
                    enter-to-class="opacity-100"
                    leave-active-class="transition duration-150 ease-in"
                    leave-from-class="opacity-100"
                    leave-to-class="opacity-0"
                >
                    <div
                        v-if="isDragging"
                        class="pointer-events-none absolute inset-0 z-20 flex items-center justify-center border-2 border-dashed border-primary/60 bg-background/80 p-4 backdrop-blur-sm"
                    >
                        <div
                            class="flex flex-col items-center gap-2 rounded-2xl border border-primary/20 bg-card/90 px-6 py-5 text-center shadow-lg"
                        >
                            <div
                                class="flex h-10 w-10 items-center justify-center rounded-full bg-primary/10"
                            >
                                <Paperclip class="h-5 w-5 text-primary" />
                            </div>
                            <p class="text-xs font-semibold text-foreground">
                                Drop files to attach
                            </p>
                            <p class="text-[10px] text-muted-foreground">
                                Images &amp; documents up to 5 MB
                            </p>
                        </div>
                    </div>
                </transition>

                <CardHeader
                    class="flex shrink-0 flex-row items-center justify-between space-y-0 border-b border-border/40 px-3 py-2 md:py-3 md:pr-3 md:pl-4"
                >
                    <div class="flex min-w-0 items-center gap-2">
                        <div
                            class="flex h-7 w-7 shrink-0 items-center justify-center overflow-hidden rounded-full bg-[var(--school-accent,#f59e0b)]/15 text-[var(--school-accent,#f59e0b)]"
                        >
                            <img
                                v-if="branding.logoUrl && !headerLogoFailed"
                                :src="branding.logoUrl"
                                alt="Echo"
                                class="h-5 w-5 object-contain"
                                @error="headerLogoFailed = true"
                            />
                            <AppLogoIcon v-else class="h-4 w-4" />
                        </div>
                        <div class="min-w-0">
                            <h1
                                class="truncate text-sm font-bold tracking-tight"
                            >
                                {{ currentTitle }}
                            </h1>
                            <p
                                class="hidden truncate text-[11px] text-muted-foreground sm:block"
                            >
                                {{ activeSubtitle }}
                            </p>
                        </div>
                    </div>
                    <div class="flex shrink-0 items-center gap-1.5">
                        <!-- Super Admin Inline Model Switcher -->
                        <div
                            v-if="isSuperAdmin"
                            class="relative hidden sm:block"
                        >
                            <button
                                type="button"
                                data-testid="chats-model-switcher"
                                class="flex cursor-pointer items-center gap-1.5 rounded-lg px-2 py-1 text-xs text-muted-foreground transition-colors hover:bg-muted/70 hover:text-foreground"
                                @click="
                                    modelMenuOpen = !modelMenuOpen;
                                    styleMenuOpen = false;
                                "
                            >
                                <span
                                    class="h-1.5 w-1.5 rounded-full bg-emerald-500"
                                />
                                <span class="font-medium">{{
                                    providerLabel
                                }}</span>
                                <span
                                    class="max-w-[110px] truncate font-mono text-[10px]"
                                    >{{ activeModelName }}</span
                                >
                            </button>
                            <div
                                v-if="modelMenuOpen"
                                class="absolute top-full right-0 z-40 mt-1.5 w-64 rounded-xl border border-border bg-card p-1.5 shadow-xl"
                            >
                                <button
                                    v-for="m in availableModels"
                                    :key="m.id"
                                    type="button"
                                    class="flex w-full cursor-pointer items-center justify-between gap-2 rounded-lg px-2.5 py-1.5 text-left text-xs hover:bg-muted"
                                    :class="
                                        activeModelName === m.id
                                            ? 'bg-primary/10 font-semibold text-foreground'
                                            : 'text-muted-foreground'
                                    "
                                    :disabled="modelSwitching"
                                    @click="selectModel(m.id)"
                                >
                                    <span class="truncate">{{ m.label }}</span>
                                    <span class="text-[10px] opacity-75">{{
                                        m.tier
                                    }}</span>
                                </button>
                            </div>
                        </div>

                        <!-- Response Style Preferences Popover -->
                        <div class="relative">
                            <button
                                type="button"
                                data-testid="chats-style-trigger"
                                class="flex cursor-pointer items-center gap-1.5 rounded-lg px-2 py-1 text-xs font-medium text-muted-foreground capitalize transition-colors hover:bg-muted/70 hover:text-foreground"
                                title="Response style & preferences"
                                @click="
                                    styleMenuOpen = !styleMenuOpen;
                                    modelMenuOpen = false;
                                "
                            >
                                <SlidersHorizontal class="h-3 w-3" />
                                <span>{{ responseStyle }}</span>
                            </button>
                            <div
                                v-if="styleMenuOpen"
                                data-testid="chats-style-popover"
                                class="absolute top-full right-0 z-40 mt-1.5 w-72 rounded-xl border border-border bg-card p-3 shadow-xl"
                            >
                                <p
                                    class="text-xs font-semibold text-foreground"
                                >
                                    Response Style
                                </p>
                                <div
                                    class="mt-1.5 grid grid-cols-3 gap-1 rounded-lg bg-muted p-0.5 text-[11px]"
                                >
                                    <button
                                        v-for="opt in [
                                            'concise',
                                            'balanced',
                                            'detailed',
                                        ] as const"
                                        :key="opt"
                                        type="button"
                                        class="cursor-pointer rounded-md py-1 font-medium capitalize transition-colors"
                                        :class="
                                            responseStyle === opt
                                                ? 'bg-background text-foreground shadow-2xs'
                                                : 'text-muted-foreground'
                                        "
                                        @click="responseStyle = opt"
                                    >
                                        {{ opt }}
                                    </button>
                                </div>
                                <Textarea
                                    v-model="customInstructions"
                                    rows="2"
                                    maxlength="600"
                                    placeholder="Custom study instructions (e.g. give step-by-step hints)..."
                                    class="mt-2 resize-none text-xs"
                                />
                                <p
                                    v-if="prefsError"
                                    class="mt-1 text-[11px] text-destructive"
                                >
                                    {{ prefsError }}
                                </p>
                                <div
                                    class="mt-2 flex items-center justify-between"
                                >
                                    <span
                                        v-if="prefsSavedMsg"
                                        class="text-[11px] font-medium text-emerald-600 dark:text-emerald-400"
                                    >
                                        {{ prefsSavedMsg }}
                                    </span>
                                    <Button
                                        type="button"
                                        size="sm"
                                        class="ml-auto h-7 text-xs"
                                        :disabled="prefsSaving"
                                        @click="savePreferences"
                                    >
                                        {{ prefsSaving ? 'Saving…' : 'Save' }}
                                    </Button>
                                </div>
                            </div>
                        </div>

                        <div class="flex shrink-0 items-center gap-1 md:hidden">
                            <Button
                                type="button"
                                variant="ghost"
                                size="icon"
                                class="h-9 w-9 rounded-xl"
                                title="New chat"
                                :disabled="
                                    !aiChatEnabled ||
                                    isCreatingSession ||
                                    isLoading
                                "
                                @click="createNewChat"
                            >
                                <Plus class="h-4 w-4" />
                            </Button>
                            <Button
                                type="button"
                                variant="ghost"
                                size="icon"
                                class="h-9 w-9 rounded-xl"
                                title="Chat history"
                                aria-haspopup="dialog"
                                data-tour="chats-history"
                                :aria-expanded="isMobileHistoryOpen"
                                @click="isMobileHistoryOpen = true"
                            >
                                <History class="h-4 w-4" />
                            </Button>
                        </div>
                    </div>
                </CardHeader>

                <CardContent
                    ref="scrollContainer"
                    data-lenis-prevent
                    class="min-h-0 flex-1 scrollbar-thin space-y-3 overflow-y-auto overscroll-contain p-3 sm:p-4"
                    @scroll="handleScroll"
                >
                    <div
                        v-if="!isNewChat && hasOlderMessages"
                        class="flex justify-center pb-1"
                    >
                        <button
                            type="button"
                            class="rounded-full border border-border/60 bg-card px-4 py-2 text-xs font-medium text-muted-foreground transition-colors hover:bg-muted hover:text-foreground disabled:opacity-50"
                            :disabled="isLoadingOlderMessages"
                            @click="loadOlderMessages"
                        >
                            {{
                                isLoadingOlderMessages
                                    ? 'Loading earlier messages…'
                                    : 'Load earlier messages'
                            }}
                        </button>
                    </div>

                    <template v-if="isNewChat">
                        <!-- The inner wrapper centers itself with auto margins,
                             so the welcome content can't be clipped at the top
                             on short viewports (unlike justify-center). -->
                        <div
                            data-testid="chat-welcome"
                            class="relative flex min-h-full flex-col items-center px-1 pt-2 pb-6 text-center sm:px-4 sm:py-10"
                        >
                            <div
                                class="relative z-10 m-auto flex w-full max-w-2xl flex-col items-center"
                            >
                                <!-- Command welcome presence -->
                                <div
                                    class="welcome-logo flex flex-col items-center"
                                >
                                    <ChatAiOrb
                                        size="lg"
                                        animate-idle
                                        :color="brandAccentColor"
                                        class="max-sm:h-20 max-sm:w-20"
                                    />
                                </div>

                                <!-- Greeting -->
                                <div
                                    class="welcome-greeting mt-2 space-y-2.5 text-center"
                                >
                                    <span
                                        class="inline-flex items-center gap-1.5 rounded-full border border-[var(--school-accent,#f59e0b)]/25 bg-[var(--school-accent,#f59e0b)]/10 px-3 py-1 text-[11px] font-semibold tracking-wide text-[var(--school-accent,#f59e0b)]"
                                    >
                                        <span
                                            class="h-1.5 w-1.5 rounded-full bg-[var(--school-accent,#f59e0b)]"
                                        />
                                        {{ greetingLine }}
                                    </span>
                                    <h1
                                        class="mx-auto max-w-[18rem] text-2xl leading-[1.12] font-semibold tracking-tight text-balance text-foreground sm:max-w-none sm:text-[2.65rem]"
                                    >
                                        How can I help you today?
                                    </h1>
                                    <p
                                        class="mx-auto max-w-md text-xs leading-relaxed text-muted-foreground/85 sm:text-sm"
                                    >
                                        Ask about upcoming assignments, exam
                                        dates, lesson summaries, or check your
                                        course &amp; study progress.
                                    </p>
                                </div>

                                <!-- Centered input card -->
                                <form
                                    v-if="aiChatEnabled"
                                    data-tour="chats-composer"
                                    class="welcome-input mt-5 w-full max-w-2xl sm:mt-8"
                                    @submit.prevent="() => sendMessage()"
                                >
                                    <div
                                        v-if="attachmentError"
                                        class="mb-3 rounded-xl border border-destructive/20 bg-destructive/10 px-3.5 py-2 text-left text-xs text-destructive"
                                    >
                                        {{ attachmentError }}
                                    </div>
                                    <div
                                        v-if="attachments.length > 0"
                                        class="mb-3 flex flex-wrap gap-2 text-left"
                                    >
                                        <div
                                            v-for="(att, index) in attachments"
                                            :key="att.name + index"
                                            class="group flex max-w-[220px] items-center gap-2 rounded-xl border border-border/50 bg-background/80 p-1.5 shadow-xs"
                                        >
                                            <img
                                                v-if="
                                                    att.kind === 'image' &&
                                                    att.url
                                                "
                                                :src="att.url"
                                                :alt="att.name"
                                                class="h-10 w-10 shrink-0 rounded-lg object-cover"
                                            />
                                            <div
                                                v-else
                                                class="flex h-10 w-10 shrink-0 items-center justify-center rounded-lg bg-primary/10 text-primary"
                                            >
                                                <FileText class="h-4 w-4" />
                                            </div>
                                            <div class="min-w-0 flex-1">
                                                <p
                                                    class="truncate text-xs font-medium text-foreground"
                                                >
                                                    {{ att.name }}
                                                </p>
                                                <p
                                                    class="text-[10px] text-muted-foreground"
                                                >
                                                    {{
                                                        formatFileSize(att.size)
                                                    }}
                                                </p>
                                            </div>
                                            <button
                                                type="button"
                                                class="flex h-6 w-6 shrink-0 cursor-pointer items-center justify-center rounded-md text-muted-foreground hover:bg-destructive/10 hover:text-destructive"
                                                :aria-label="`Remove ${att.name}`"
                                                @click="removeAttachment(index)"
                                            >
                                                <X class="h-3.5 w-3.5" />
                                            </button>
                                        </div>
                                    </div>
                                    <div
                                        class="group relative rounded-2xl border border-border/90 bg-card shadow-lg shadow-black/5 backdrop-blur-xl transition-all duration-200 focus-within:border-[var(--school-accent,#f59e0b)]/50 focus-within:ring-1 focus-within:ring-[var(--school-accent,#f59e0b)]/25 dark:shadow-black/35"
                                    >
                                        <div
                                            v-if="
                                                composerMenuOpen &&
                                                composerMenuItems.length > 0
                                            "
                                            data-testid="chats-composer-menu"
                                            class="absolute inset-x-0 bottom-full z-50 mb-2 rounded-xl border border-border bg-card p-1.5 text-left shadow-xl"
                                        >
                                            <button
                                                v-for="(
                                                    item, mIdx
                                                ) in composerMenuItems"
                                                :key="item.key"
                                                type="button"
                                                class="flex w-full cursor-pointer items-center justify-between gap-2 rounded-lg px-2.5 py-1.5 text-left text-xs transition-colors"
                                                :class="
                                                    mIdx === composerMenuIndex
                                                        ? 'bg-primary/10 text-foreground'
                                                        : 'text-muted-foreground hover:bg-muted'
                                                "
                                                @mousedown.prevent="
                                                    selectComposerMenuItem(item)
                                                "
                                            >
                                                <span
                                                    class="flex items-center gap-2"
                                                >
                                                    <span
                                                        class="rounded bg-muted px-1.5 py-0.5 font-mono text-[10px] font-semibold text-foreground"
                                                        >{{ item.badge }}</span
                                                    >
                                                    <span
                                                        class="font-medium text-foreground"
                                                        >{{ item.label }}</span
                                                    >
                                                </span>
                                                <span
                                                    v-if="item.description"
                                                    class="hidden text-[11px] sm:inline"
                                                >
                                                    {{ item.description }}
                                                </span>
                                            </button>
                                        </div>
                                        <Textarea
                                            ref="welcomeInputRef"
                                            v-model="inputMessage"
                                            placeholder="Message Echo, or type / for commands, @ to mention..."
                                            :maxlength="MAX_MESSAGE_CHARACTERS"
                                            class="min-h-[68px] w-full resize-none border-0 bg-transparent px-3 pt-3 pb-2 text-base leading-relaxed shadow-none placeholder:text-muted-foreground/60 focus:outline-none! focus-visible:ring-0 focus-visible:ring-offset-0 sm:min-h-[80px] sm:px-4 sm:pt-3.5 sm:text-[15px]"
                                            @input="handleComposerInput"
                                            @keydown="handleComposerKeydown"
                                        />
                                        <div
                                            class="flex items-center justify-between border-t border-border/40 px-3 py-2"
                                        >
                                            <div
                                                class="flex items-center gap-2"
                                            >
                                                <Button
                                                    type="button"
                                                    variant="ghost"
                                                    size="sm"
                                                    class="h-8 cursor-pointer gap-1.5 rounded-lg px-2 text-xs font-normal text-muted-foreground hover:bg-muted hover:text-foreground"
                                                    title="Attach files"
                                                    :disabled="isLoading"
                                                    @click="openFileDialog"
                                                >
                                                    <Paperclip
                                                        class="h-3.5 w-3.5"
                                                    />
                                                    <span>Attach</span>
                                                </Button>
                                                <span
                                                    class="hidden text-[11px] text-muted-foreground/50 sm:inline"
                                                >
                                                    · Images or documents (up to
                                                    5 MB)
                                                </span>
                                            </div>
                                            <div
                                                class="flex items-center gap-2"
                                            >
                                                <kbd
                                                    class="hidden rounded-md border border-border/70 bg-muted/60 px-1.5 py-0.5 font-mono text-[10px] font-medium text-muted-foreground/80 sm:inline"
                                                >
                                                    ↵ Enter
                                                </kbd>
                                                <Button
                                                    type="submit"
                                                    size="icon-sm"
                                                    class="h-8 w-8 cursor-pointer rounded-lg shadow-xs transition-all duration-150 active:scale-95 enabled:hover:scale-105 disabled:opacity-30"
                                                    :class="
                                                        inputMessage.trim() &&
                                                        !isLoading
                                                            ? 'bg-[var(--school-accent,#f59e0b)] text-white hover:brightness-105'
                                                            : ''
                                                    "
                                                    :disabled="
                                                        !inputMessage.trim() ||
                                                        isLoading
                                                    "
                                                >
                                                    <Send class="h-3.5 w-3.5" />
                                                </Button>
                                            </div>
                                        </div>
                                    </div>
                                    <p
                                        class="mt-2.5 text-center text-[11px] text-muted-foreground/60"
                                    >
                                        Echo can make mistakes. Verify important
                                        academic deadlines and exam details.
                                    </p>
                                </form>
                                <div
                                    v-else
                                    data-testid="chat-maintenance-message"
                                    class="welcome-input mt-5 w-full max-w-xl rounded-2xl border border-dashed border-border/60 bg-muted/30 px-5 py-4 text-sm leading-relaxed text-muted-foreground sm:mt-8"
                                    role="status"
                                >
                                    {{ maintenanceMessage }}
                                </div>

                                <!-- Suggestions (Refined Claude-style Prompt Cards) -->
                                <div
                                    v-if="aiChatEnabled"
                                    data-tour="chats-suggestions"
                                    class="welcome-suggestions mt-5 w-full max-w-2xl sm:mt-8"
                                >
                                    <div
                                        class="grid grid-cols-2 gap-2 sm:gap-2.5"
                                    >
                                        <button
                                            v-for="(chip, i) in suggestions"
                                            :key="i"
                                            type="button"
                                            @click="useSuggestion(chip.message)"
                                            class="group relative flex min-h-[4.25rem] cursor-pointer items-center justify-between rounded-2xl border border-border/75 bg-card/80 px-3 py-3 text-left shadow-xs transition-all duration-200 hover:-translate-y-0.5 hover:border-[var(--school-accent,#f59e0b)]/45 hover:bg-card hover:shadow-md sm:px-4"
                                        >
                                            <div
                                                class="flex min-w-0 items-center gap-2.5 sm:gap-3 sm:pr-2"
                                            >
                                                <div
                                                    class="flex h-9 w-9 shrink-0 items-center justify-center rounded-xl border border-border/50 bg-muted/60 text-foreground/85 transition-colors duration-200 group-hover:border-[var(--school-accent,#f59e0b)]/30 group-hover:bg-[var(--school-accent,#f59e0b)]/15 group-hover:text-[var(--school-accent,#f59e0b)]"
                                                >
                                                    <component
                                                        :is="
                                                            getSuggestionMeta(
                                                                chip,
                                                            ).icon
                                                        "
                                                        class="h-4 w-4"
                                                    />
                                                </div>
                                                <div class="min-w-0">
                                                    <p
                                                        class="text-xs leading-snug font-semibold text-foreground sm:truncate sm:text-[13px]"
                                                    >
                                                        {{
                                                            getSuggestionMeta(
                                                                chip,
                                                            ).title
                                                        }}
                                                    </p>
                                                    <p
                                                        class="hidden truncate text-[11.5px] text-muted-foreground sm:block"
                                                    >
                                                        {{
                                                            getSuggestionMeta(
                                                                chip,
                                                            ).description
                                                        }}
                                                    </p>
                                                </div>
                                            </div>
                                            <ArrowUpRight
                                                class="hidden h-4 w-4 shrink-0 text-muted-foreground/40 transition-transform duration-200 group-hover:translate-x-0.5 group-hover:-translate-y-0.5 group-hover:text-[var(--school-accent,#f59e0b)] sm:block"
                                            />
                                        </button>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </template>

                    <template v-else>
                        <div class="mx-auto w-full max-w-3xl space-y-6 py-2">
                            <!-- Keyed by index (not id): chat messages only ever
                                 append, and the non-streaming fallback replaces
                                 the locally-pushed messages with persisted server
                                 messages after each reply. A stable index key keeps
                                 the same DOM node, so bubbles don't replay their
                                 entrance animation when the server data arrives. -->
                            <div
                                v-for="(msg, index) in messages"
                                :key="index"
                                class="message-enter group/turn flex w-full gap-3"
                                :class="[
                                    msg.role === 'user'
                                        ? 'message-enter-user ml-auto max-w-[85%] flex-row-reverse'
                                        : 'message-enter-assistant',
                                ]"
                            >
                                <div
                                    :class="[
                                        'flex h-7 w-7 shrink-0 items-center justify-center rounded-full shadow-xs',
                                        msg.role === 'user'
                                            ? 'bg-zinc-200/90 text-zinc-700 dark:bg-zinc-800 dark:text-zinc-200'
                                            : 'mt-0.5 overflow-hidden border border-border/60 bg-background',
                                    ]"
                                >
                                    <User
                                        v-if="msg.role === 'user'"
                                        class="h-3.5 w-3.5"
                                    />
                                    <ChatAiOrb
                                        v-else
                                        size="status"
                                        :state="
                                            msg.typing && isLoading
                                                ? 'thinking'
                                                : 'idle'
                                        "
                                        :color="brandAccentColor"
                                    />
                                </div>
                                <div
                                    v-if="msg.role === 'user'"
                                    class="rounded-2xl rounded-tr-sm border border-border/60 bg-zinc-100/95 px-4 py-2.5 text-[13.5px] leading-relaxed text-zinc-900 shadow-xs dark:border-white/10 dark:bg-zinc-800/85 dark:text-zinc-100"
                                >
                                    <div
                                        v-if="msg.attachments?.length"
                                        class="mb-1.5 flex flex-wrap gap-1"
                                    >
                                        <div
                                            v-for="(
                                                att, attIndex
                                            ) in msg.attachments"
                                            :key="attIndex"
                                            class="flex items-center gap-1 rounded-md bg-background/70 px-1.5 py-0.5"
                                        >
                                            <img
                                                v-if="
                                                    att.kind === 'image' &&
                                                    att.url
                                                "
                                                :src="att.url"
                                                :alt="att.name"
                                                class="h-4 w-4 rounded object-cover"
                                            />
                                            <FileText
                                                v-else-if="
                                                    att.kind === 'document'
                                                "
                                                class="h-3 w-3 shrink-0"
                                            />
                                            <ImageIcon
                                                v-else
                                                class="h-3 w-3 shrink-0"
                                            />
                                            <span
                                                class="max-w-[100px] truncate text-[10px] font-medium"
                                            >
                                                {{ att.name }}
                                            </span>
                                        </div>
                                    </div>
                                    <div
                                        v-if="editingIndex === index"
                                        class="w-64 space-y-2 sm:w-80"
                                    >
                                        <Textarea
                                            v-model="editingText"
                                            rows="3"
                                            class="resize-none bg-background text-xs sm:text-sm"
                                            @keydown.escape.prevent="
                                                cancelEditMessage
                                            "
                                        />
                                        <div class="flex justify-end gap-1.5">
                                            <Button
                                                type="button"
                                                variant="ghost"
                                                size="sm"
                                                class="h-7 text-xs"
                                                @click="cancelEditMessage"
                                            >
                                                Cancel
                                            </Button>
                                            <Button
                                                type="button"
                                                size="sm"
                                                class="h-7 text-xs"
                                                :disabled="
                                                    !editingText.trim() ||
                                                    isLoading
                                                "
                                                @click="
                                                    submitEditedMessage(index)
                                                "
                                            >
                                                Save &amp; Submit
                                            </Button>
                                        </div>
                                    </div>
                                    <template v-else>{{
                                        msg.content
                                    }}</template>
                                </div>
                                <button
                                    v-if="
                                        msg.role === 'user' &&
                                        editingIndex !== index &&
                                        !isLoading
                                    "
                                    type="button"
                                    data-testid="chats-edit-message"
                                    class="mt-2 flex h-6 w-6 shrink-0 cursor-pointer items-center justify-center rounded-md text-muted-foreground opacity-0 transition-opacity group-hover/turn:opacity-100 hover:bg-muted hover:text-foreground focus:opacity-100"
                                    title="Edit & re-run"
                                    aria-label="Edit message"
                                    @click="startEditMessage(index)"
                                >
                                    <Pencil class="h-3 w-3" />
                                </button>
                                <!-- Assistant side (open-canvas): unified quiet
                                     Thinking / Thought trace stacked above clean
                                     open-canvas prose. -->
                                <div
                                    v-else
                                    class="flex min-w-0 flex-1 flex-col items-start gap-2"
                                >
                                    <ChatThoughtTrace
                                        v-if="hasTraceForMessage(msg)"
                                        :open="msg.traceOpen !== false"
                                        :active="
                                            Boolean(msg.typing && !msg.content)
                                        "
                                        :elapsed-ms="msg.elapsedMs"
                                        :thinking-seconds="msg.thinkingMs"
                                        :steps="msg.activitySteps ?? []"
                                        :thinking="msg.thinking"
                                        @update:open="msg.traceOpen = $event"
                                    />

                                    <div
                                        v-if="msg.content"
                                        class="chat-markdown max-w-full text-[14px] leading-relaxed text-foreground"
                                    >
                                        <span
                                            v-html="
                                                renderMarkdown(
                                                    msg.content,
                                                    Boolean(msg.typing),
                                                )
                                            "
                                        />
                                        <span
                                            v-if="msg.typing"
                                            class="ml-0.5 inline-block h-4 w-1.5 animate-pulse rounded-xs bg-[var(--school-accent,#f59e0b)] align-middle"
                                        />
                                    </div>

                                    <div
                                        v-if="
                                            !msg.typing &&
                                            extractChatArtifact(msg.content)
                                        "
                                        class="mt-1 flex w-full max-w-md items-center justify-between gap-2 rounded-xl border border-border/70 bg-card px-3 py-2 text-xs"
                                    >
                                        <div class="min-w-0">
                                            <p
                                                class="truncate font-semibold text-foreground"
                                            >
                                                {{
                                                    extractChatArtifact(
                                                        msg.content,
                                                    )?.title
                                                }}
                                            </p>
                                            <p
                                                class="text-[10px] text-muted-foreground uppercase"
                                            >
                                                {{
                                                    extractChatArtifact(
                                                        msg.content,
                                                    )?.kind
                                                }}
                                            </p>
                                        </div>
                                        <Button
                                            type="button"
                                            size="sm"
                                            class="h-7 shrink-0 text-[11px]"
                                            @click="
                                                openChatArtifact(
                                                    extractChatArtifact(
                                                        msg.content,
                                                    )!,
                                                )
                                            "
                                        >
                                            Open Canvas
                                        </Button>
                                    </div>

                                    <div
                                        v-if="!msg.typing && msg.content"
                                        class="space-y-1.5 pt-0.5"
                                    >
                                        <div
                                            class="flex flex-wrap items-center gap-2"
                                        >
                                            <button
                                                type="button"
                                                data-chat-action
                                                class="inline-flex cursor-pointer items-center gap-1 rounded-md px-1.5 py-0.5 text-[11px] text-muted-foreground transition-colors hover:bg-muted hover:text-foreground"
                                                @click="
                                                    copyAssistantReply(
                                                        msg.content,
                                                        index,
                                                    )
                                                "
                                            >
                                                <Check
                                                    v-if="
                                                        copiedMessageIndex ===
                                                        index
                                                    "
                                                    class="h-3 w-3 text-emerald-500"
                                                />
                                                <Copy v-else class="h-3 w-3" />
                                                <span>{{
                                                    copiedMessageIndex === index
                                                        ? 'Copied'
                                                        : 'Copy'
                                                }}</span>
                                            </button>

                                            <button
                                                v-if="
                                                    index ===
                                                    messages.length - 1
                                                "
                                                type="button"
                                                data-chat-action
                                                class="inline-flex cursor-pointer items-center gap-1 rounded-md px-1.5 py-0.5 text-[11px] text-muted-foreground transition-colors hover:bg-muted hover:text-foreground disabled:cursor-not-allowed disabled:opacity-40"
                                                :disabled="isLoading"
                                                @click="regenerateReply(index)"
                                            >
                                                <RotateCcw class="h-3 w-3" />
                                                <span>Regenerate</span>
                                            </button>

                                            <template v-if="msg.id">
                                                <button
                                                    type="button"
                                                    data-chat-action
                                                    data-testid="chats-feedback-up"
                                                    class="inline-flex cursor-pointer items-center rounded-md p-1 transition-colors"
                                                    :class="
                                                        msg.feedback === 'up'
                                                            ? 'bg-emerald-500/15 text-emerald-600 dark:text-emerald-400'
                                                            : 'text-muted-foreground hover:bg-muted hover:text-foreground'
                                                    "
                                                    title="Helpful"
                                                    aria-label="Helpful"
                                                    @click="
                                                        submitFeedback(
                                                            msg,
                                                            msg.feedback ===
                                                                'up'
                                                                ? null
                                                                : 'up',
                                                        )
                                                    "
                                                >
                                                    <ThumbsUp class="h-3 w-3" />
                                                </button>
                                                <button
                                                    type="button"
                                                    data-chat-action
                                                    data-testid="chats-feedback-down"
                                                    class="inline-flex cursor-pointer items-center rounded-md p-1 transition-colors"
                                                    :class="
                                                        msg.feedback === 'down'
                                                            ? 'bg-destructive/15 text-destructive'
                                                            : 'text-muted-foreground hover:bg-muted hover:text-foreground'
                                                    "
                                                    title="Not helpful"
                                                    aria-label="Not helpful"
                                                    @click="
                                                        submitFeedback(
                                                            msg,
                                                            msg.feedback ===
                                                                'down'
                                                                ? null
                                                                : 'down',
                                                        )
                                                    "
                                                >
                                                    <ThumbsDown
                                                        class="h-3 w-3"
                                                    />
                                                </button>
                                            </template>
                                        </div>

                                        <div
                                            v-if="msg.feedback === 'down'"
                                            class="flex flex-wrap items-center gap-1.5"
                                        >
                                            <span
                                                class="text-[10px] text-muted-foreground"
                                            >
                                                What felt off?
                                            </span>
                                            <button
                                                v-for="reason in [
                                                    'Too verbose',
                                                    'Inaccurate',
                                                    'Formatting',
                                                    'Missed context',
                                                ]"
                                                :key="reason"
                                                type="button"
                                                class="cursor-pointer rounded-full border px-2 py-0.5 text-[10px] transition-colors"
                                                :class="
                                                    msg.feedbackNote === reason
                                                        ? 'border-destructive/40 bg-destructive/10 text-destructive'
                                                        : 'border-border text-muted-foreground hover:text-foreground'
                                                "
                                                @click="
                                                    submitFeedback(
                                                        msg,
                                                        'down',
                                                        reason,
                                                    )
                                                "
                                            >
                                                {{ reason }}
                                            </button>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <div
                                v-if="isAdmin && aiActions.length > 0"
                                class="message-enter ml-10 flex max-w-3xl flex-col gap-3"
                            >
                                <AiActionApprovalCard
                                    v-for="action in aiActions"
                                    :key="action.id"
                                    :action="action"
                                    @updated="updateAiAction"
                                />
                            </div>

                            <div
                                v-if="showSuggestions"
                                class="message-enter flex flex-wrap gap-1.5 pl-10"
                            >
                                <button
                                    v-for="(chip, i) in suggestions"
                                    :key="i"
                                    @click="useSuggestion(chip.message)"
                                    class="cursor-pointer rounded-lg border border-border/60 bg-card px-3 py-1.5 text-xs font-medium text-muted-foreground transition-colors hover:border-foreground/25 hover:text-foreground"
                                >
                                    {{ chip.label }}
                                </button>
                            </div>
                        </div>
                    </template>
                </CardContent>

                <CardFooter
                    v-if="!isNewChat"
                    class="relative border-t border-border/40 bg-background px-2 py-2 pt-2 sm:p-3 sm:pt-3"
                >
                    <transition
                        enter-active-class="transition duration-150 ease-out"
                        enter-from-class="translate-y-2 opacity-0"
                        enter-to-class="translate-y-0 opacity-100"
                        leave-active-class="transition duration-150 ease-in"
                        leave-from-class="translate-y-0 opacity-100"
                        leave-to-class="translate-y-2 opacity-0"
                    >
                        <button
                            v-if="messages.length > 0 && !isNearBottom"
                            type="button"
                            data-testid="chat-scroll-to-bottom"
                            aria-label="Scroll to latest message"
                            class="absolute bottom-full left-1/2 z-20 mb-3 flex -translate-x-1/2 cursor-pointer items-center gap-1.5 rounded-full border border-border/70 bg-background/95 px-3 py-1.5 text-xs font-medium text-foreground shadow-md backdrop-blur-sm transition hover:bg-muted"
                            @click="scrollToBottom({ smooth: true })"
                        >
                            <ArrowDown class="h-3.5 w-3.5" />
                            <span>Latest</span>
                        </button>
                    </transition>
                    <!-- Attachment validation error -->
                    <transition
                        enter-active-class="transition duration-300 ease-out"
                        enter-from-class="translate-y-2 opacity-0"
                        enter-to-class="translate-y-0 opacity-100"
                        leave-active-class="transition duration-200 ease-in"
                        leave-from-class="translate-y-0 opacity-100"
                        leave-to-class="translate-y-2 opacity-0"
                    >
                        <div
                            v-if="aiChatEnabled && attachmentError"
                            class="w-full rounded-lg border border-red-500/20 bg-red-500/10 px-3 py-1.5 text-[11px] text-red-700/80 dark:text-red-300/70"
                        >
                            ⚠ {{ attachmentError }}
                        </div>
                    </transition>

                    <form
                        v-if="aiChatEnabled"
                        data-tour="chats-composer"
                        class="relative mx-auto flex w-full max-w-3xl flex-col items-stretch gap-1.5"
                        @submit.prevent="() => sendMessage()"
                    >
                        <div
                            v-if="
                                composerMenuOpen && composerMenuItems.length > 0
                            "
                            data-testid="chats-composer-menu"
                            class="absolute inset-x-0 bottom-full z-50 mb-2 rounded-xl border border-border bg-card p-1.5 text-left shadow-xl"
                        >
                            <button
                                v-for="(item, mIdx) in composerMenuItems"
                                :key="item.key"
                                type="button"
                                class="flex w-full cursor-pointer items-center justify-between gap-2 rounded-lg px-2.5 py-1.5 text-left text-xs transition-colors"
                                :class="
                                    mIdx === composerMenuIndex
                                        ? 'bg-primary/10 text-foreground'
                                        : 'text-muted-foreground hover:bg-muted'
                                "
                                @mousedown.prevent="
                                    selectComposerMenuItem(item)
                                "
                            >
                                <span class="flex items-center gap-2">
                                    <span
                                        class="rounded bg-muted px-1.5 py-0.5 font-mono text-[10px] font-semibold text-foreground"
                                    >
                                        {{ item.badge }}
                                    </span>
                                    <span class="font-medium text-foreground">
                                        {{ item.label }}
                                    </span>
                                </span>
                                <span
                                    v-if="item.description"
                                    class="hidden text-[11px] sm:inline"
                                >
                                    {{ item.description }}
                                </span>
                            </button>
                        </div>
                        <!-- Attached files -->
                        <div
                            v-if="attachments.length > 0"
                            class="flex flex-wrap gap-1.5"
                        >
                            <div
                                v-for="(att, index) in attachments"
                                :key="att.name + index"
                                class="group flex max-w-[240px] items-center gap-1.5 rounded-lg border border-border/50 bg-background/70 py-1 pr-1 pl-1.5"
                            >
                                <img
                                    v-if="att.kind === 'image' && att.url"
                                    :src="att.url"
                                    :alt="att.name"
                                    class="h-6 w-6 shrink-0 rounded object-cover"
                                />
                                <div
                                    v-else
                                    class="flex h-6 w-6 shrink-0 items-center justify-center rounded bg-primary/10 text-primary"
                                >
                                    <FileText class="h-3.5 w-3.5" />
                                </div>
                                <div class="min-w-0">
                                    <p
                                        class="max-w-[130px] truncate text-[10px] leading-tight font-medium text-foreground"
                                    >
                                        {{ att.name }}
                                    </p>
                                    <p
                                        class="text-[9px] leading-tight text-muted-foreground"
                                    >
                                        {{ formatFileSize(att.size) }}
                                    </p>
                                </div>
                                <button
                                    type="button"
                                    class="flex h-5 w-5 shrink-0 items-center justify-center rounded-full text-muted-foreground transition-colors hover:bg-red-500/10 hover:text-red-500"
                                    :aria-label="`Remove ${att.name}`"
                                    @click="removeAttachment(index)"
                                >
                                    <X class="h-3 w-3" />
                                </button>
                            </div>
                        </div>

                        <!-- Textarea row -->
                        <div class="flex w-full items-end gap-2">
                            <Button
                                type="button"
                                variant="ghost"
                                size="icon"
                                class="h-10 w-10 shrink-0 rounded-xl text-muted-foreground hover:bg-muted hover:text-foreground"
                                title="Attach a file"
                                :disabled="isLoading"
                                @click="openFileDialog"
                            >
                                <Paperclip class="h-4 w-4" />
                            </Button>
                            <Textarea
                                v-model="inputMessage"
                                rows="1"
                                :placeholder="composerPlaceholder"
                                :maxlength="MAX_MESSAGE_CHARACTERS"
                                class="max-h-[120px] min-h-[40px] flex-1 resize-none rounded-xl border-border/40 bg-background/60 px-3.5 py-2.5 text-[13px] placeholder:text-muted-foreground/50 focus-visible:ring-1 focus-visible:ring-[var(--school-accent,#f59e0b)]/40"
                                @input="handleComposerInput"
                                @keydown="handleComposerKeydown"
                            />
                            <Button
                                v-if="isLoading"
                                type="button"
                                size="icon"
                                class="h-10 w-10 shrink-0 rounded-xl shadow-md"
                                title="Stop generating"
                                aria-label="Stop generating"
                                @click="stopGenerating"
                            >
                                <Square class="h-4 w-4" />
                            </Button>
                            <Button
                                v-else
                                type="submit"
                                size="icon"
                                class="h-10 w-10 shrink-0 rounded-xl shadow-md transition-all"
                                :class="
                                    inputMessage.trim() && !isLoading
                                        ? 'bg-[var(--school-accent,#f59e0b)] text-white hover:brightness-105'
                                        : ''
                                "
                                :disabled="!inputMessage.trim() || isLoading"
                            >
                                <Send class="h-4 w-4" />
                            </Button>
                        </div>
                    </form>
                    <div
                        v-else
                        data-testid="chat-maintenance-message"
                        class="w-full rounded-xl border border-dashed border-border/60 bg-muted/30 px-4 py-3 text-center text-xs leading-relaxed text-muted-foreground"
                        role="status"
                    >
                        {{ maintenanceMessage }}
                    </div>
                </CardFooter>
            </Card>

            <!-- ─── Student Artifact Canvas Split Pane ─── -->
            <aside
                v-if="activeArtifact"
                data-testid="chats-artifact-preview"
                class="flex w-full shrink-0 flex-col border-l border-border/60 bg-card md:w-[420px] lg:w-[460px]"
            >
                <div
                    class="flex items-center justify-between gap-2 border-b border-border/60 px-4 py-2.5"
                >
                    <div class="min-w-0">
                        <p
                            class="truncate text-xs font-semibold text-foreground"
                        >
                            {{ activeArtifact.title }}
                        </p>
                        <p class="text-[10px] text-muted-foreground uppercase">
                            {{ activeArtifact.kind }}
                        </p>
                    </div>
                    <div class="flex items-center gap-1.5">
                        <div
                            class="inline-flex rounded-lg bg-muted p-0.5 text-[11px]"
                        >
                            <button
                                type="button"
                                class="cursor-pointer rounded-md px-2 py-0.5 font-medium"
                                :class="
                                    artifactPreviewTab === 'preview'
                                        ? 'bg-background text-foreground shadow-2xs'
                                        : 'text-muted-foreground'
                                "
                                @click="artifactPreviewTab = 'preview'"
                            >
                                Preview
                            </button>
                            <button
                                type="button"
                                class="cursor-pointer rounded-md px-2 py-0.5 font-medium"
                                :class="
                                    artifactPreviewTab === 'raw'
                                        ? 'bg-background text-foreground shadow-2xs'
                                        : 'text-muted-foreground'
                                "
                                @click="artifactPreviewTab = 'raw'"
                            >
                                Raw
                            </button>
                        </div>
                        <button
                            type="button"
                            class="cursor-pointer rounded-md p-1 text-muted-foreground hover:bg-muted hover:text-foreground"
                            aria-label="Close artifact"
                            @click="activeArtifact = null"
                        >
                            <X class="h-4 w-4" />
                        </button>
                    </div>
                </div>
                <div
                    data-lenis-prevent
                    class="min-h-0 flex-1 overflow-y-auto overscroll-contain p-4"
                >
                    <div
                        v-if="artifactPreviewTab === 'preview'"
                        class="chat-markdown text-[13.5px] leading-relaxed text-foreground"
                        v-html="
                            renderMarkdown(
                                activeArtifact.kind === 'csv'
                                    ? '```csv\n' +
                                          activeArtifact.content +
                                          '\n```'
                                    : activeArtifact.content,
                            )
                        "
                    />
                    <Textarea
                        v-else
                        v-model="activeArtifact.content"
                        rows="18"
                        class="font-mono text-xs"
                    />
                </div>
                <div
                    class="flex items-center justify-end gap-2 border-t border-border/60 px-4 py-2.5"
                >
                    <Button
                        type="button"
                        variant="outline"
                        size="sm"
                        class="h-7 text-xs"
                        @click="
                            copyAssistantReply(activeArtifact.content, -999)
                        "
                    >
                        Copy
                    </Button>
                    <Button
                        type="button"
                        size="sm"
                        class="h-7 text-xs"
                        @click="downloadArtifact"
                    >
                        Download .{{ activeArtifact.extension }}
                    </Button>
                </div>
            </aside>
        </div>

        <!-- ─── Mobile chat history ─── -->
        <MobileBottomSheet
            :open="isMobileHistoryOpen"
            title="Chats"
            @close="isMobileHistoryOpen = false"
        >
            <div class="sheet-section px-1 pb-1">
                <button
                    type="button"
                    class="sheet-item flex w-full items-center gap-3 rounded-xl px-3 py-3 text-left transition-all hover:bg-muted/50 active:scale-[0.98]"
                    :disabled="!aiChatEnabled || isCreatingSession || isLoading"
                    @click="
                        isMobileHistoryOpen = false;
                        createNewChat();
                    "
                >
                    <div
                        class="flex h-9 w-9 shrink-0 items-center justify-center rounded-xl bg-primary/10 text-primary"
                    >
                        <Plus class="h-4 w-4" />
                    </div>
                    <div class="min-w-0 flex-1">
                        <p class="text-sm font-semibold text-foreground">
                            New chat
                        </p>
                        <p class="text-[11px] text-muted-foreground">
                            Start a fresh conversation
                        </p>
                    </div>
                </button>
            </div>

            <div class="sheet-section mx-3 my-2 h-px bg-border/60" />

            <div class="sheet-section space-y-0.5 px-1 pb-2">
                <MascotEmptyState
                    v-if="sessions.length === 0"
                    mascot="chat"
                    :size="120"
                    bare
                    title="No conversations yet"
                    description="Start a chat with Echo and it will appear here."
                />
                <div
                    v-for="session in sessions"
                    :key="session.id"
                    class="sheet-item flex items-center gap-1"
                >
                    <Link
                        :href="chatsShow({ session: String(session.id) }).url"
                        class="flex min-w-0 flex-1 items-center gap-3 rounded-xl px-3 py-2.5 transition-all hover:bg-muted/50 active:scale-[0.98]"
                        :class="
                            activeSession?.id === session.id
                                ? 'bg-muted/60'
                                : ''
                        "
                        @click="isMobileHistoryOpen = false"
                    >
                        <div
                            class="flex h-9 w-9 shrink-0 items-center justify-center rounded-xl bg-muted/60 text-muted-foreground"
                        >
                            <Bot class="h-4 w-4" />
                        </div>
                        <div class="min-w-0 flex-1">
                            <p class="truncate text-sm font-semibold">
                                {{ session.title }}
                            </p>
                            <p class="text-[11px] text-muted-foreground">
                                {{ session.updatedAtHuman || 'Recent' }}
                                <span v-if="session.messageCount">
                                    · {{ session.messageCount }}
                                </span>
                            </p>
                        </div>
                    </Link>
                    <button
                        type="button"
                        class="mr-1 flex h-9 w-9 shrink-0 items-center justify-center rounded-lg text-muted-foreground hover:bg-destructive/10 hover:text-destructive"
                        :aria-label="`Delete ${session.title}`"
                        @click="
                            isMobileHistoryOpen = false;
                            openDeleteModal(session);
                        "
                    >
                        <Trash2 class="h-4 w-4" />
                    </button>
                </div>
                <button
                    v-if="hasMoreSessions"
                    type="button"
                    class="mt-2 w-full rounded-xl border border-border/60 px-3 py-2.5 text-xs font-medium text-muted-foreground hover:bg-muted/50 disabled:opacity-50"
                    :disabled="isLoadingSessions"
                    @click="loadOlderSessions"
                >
                    {{ isLoadingSessions ? 'Loading…' : 'Load older chats' }}
                </button>
            </div>
        </MobileBottomSheet>

        <!-- ─── Delete Confirmation ─── -->
        <ResponsiveModal
            :open="!!sessionToDelete"
            title="Delete chat?"
            description="This conversation and all of its messages will be permanently deleted."
            @close="sessionToDelete = null"
        >
            <div
                class="flex w-full flex-col-reverse gap-2 sm:flex-row sm:justify-end"
            >
                <Button
                    variant="outline"
                    class="w-full sm:w-auto"
                    :disabled="isDeletingSession"
                    @click="sessionToDelete = null"
                >
                    Cancel
                </Button>
                <Button
                    variant="destructive"
                    class="w-full gap-2 sm:w-auto"
                    :disabled="isDeletingSession"
                    @click="confirmDelete"
                >
                    <Trash2 class="h-4 w-4" />
                    {{ isDeletingSession ? 'Deleting…' : 'Delete chat' }}
                </Button>
            </div>
        </ResponsiveModal>

        <!-- First-visit walkthrough (per user, per device) -->
        <OnboardingTour
            tour-id="chats"
            :steps="chatsTourSteps"
            :can-start="!sessionToDelete && !isMobileHistoryOpen"
            :start-delay="900"
        />
    </AppLayout>
</template>

<style scoped>
.scrollbar-thin {
    scrollbar-width: thin;
    scrollbar-color: var(--color-border) transparent;
}

.scrollbar-thin::-webkit-scrollbar {
    width: 4px;
}

.scrollbar-thin::-webkit-scrollbar-track {
    background: transparent;
}

.scrollbar-thin::-webkit-scrollbar-thumb {
    background-color: var(--color-border);
    border-radius: 999px;
}

.reka-collapsible-content {
    overflow: hidden;
}

.reka-collapsible-content[data-state='open'] {
    animation: slide-down 0.2s ease-out;
}

.reka-collapsible-content[data-state='closed'] {
    animation: slide-up 0.15s ease-out;
}

@keyframes slide-down {
    from {
        height: 0;
        opacity: 0;
    }
    to {
        height: var(--reka-collapsible-content-height);
        opacity: 1;
    }
}

@keyframes slide-up {
    from {
        height: var(--reka-collapsible-content-height);
        opacity: 1;
    }
    to {
        height: 0;
        opacity: 0;
    }
}

/* Entrance animation for chat elements — new message bubbles, the suggestion
   chips and the loading indicator fade in and slide up. Bubbles are
   directional: user messages slide in from the right, assistant replies from
   the left. */
.message-enter {
    animation: message-enter 0.2s cubic-bezier(0.23, 1, 0.32, 1) both;
}

.message-enter-user {
    animation-name: message-enter-user;
}

.message-enter-assistant {
    animation-name: message-enter-assistant;
}

@keyframes message-enter {
    from {
        opacity: 0;
        transform: translateY(6px);
    }
    to {
        opacity: 1;
        transform: translateY(0);
    }
}

@keyframes message-enter-user {
    from {
        opacity: 0;
        transform: translate(14px, 6px);
    }
    to {
        opacity: 1;
        transform: translate(0, 0);
    }
}

@keyframes message-enter-assistant {
    from {
        opacity: 0;
        transform: translate(-14px, 6px);
    }
    to {
        opacity: 1;
        transform: translate(0, 0);
    }
}

@keyframes message-fade {
    from {
        opacity: 0;
    }
    to {
        opacity: 1;
    }
}

@media (prefers-reduced-motion: reduce) {
    .message-enter {
        animation: message-fade 0.15s ease-out both;
    }
}

/* Snappy staggered entrance for the new-chat welcome view.
   Uses backwards fill-mode so hover transforms on starter cards still apply. */
.welcome-logo,
.welcome-greeting,
.welcome-input,
.welcome-suggestions {
    animation: welcome-enter 0.2s cubic-bezier(0.23, 1, 0.32, 1) backwards;
}

.welcome-logo {
    animation-name: welcome-logo-in;
}

.welcome-greeting {
    animation-delay: 35ms;
}

.welcome-input {
    animation-delay: 70ms;
}

.welcome-suggestions {
    animation-delay: 105ms;
}

@keyframes welcome-enter {
    from {
        opacity: 0;
        transform: translateY(10px);
    }
    to {
        opacity: 1;
        transform: translateY(0);
    }
}

@keyframes welcome-logo-in {
    from {
        opacity: 0;
        transform: translateY(8px) scale(0.92);
    }
    to {
        opacity: 1;
        transform: translateY(0) scale(1);
    }
}

@keyframes welcome-fade {
    from {
        opacity: 0;
    }
    to {
        opacity: 1;
    }
}

@media (prefers-reduced-motion: reduce) {
    .welcome-logo,
    .welcome-greeting,
    .welcome-input,
    .welcome-suggestions {
        animation: welcome-fade 0.2s ease-out both;
    }
}

/* Rendered markdown inside Echo's assistant messages (v-html content needs
   :deep() to be reached by scoped styles). Mirrors the widget's styling. */
.chat-markdown {
    line-height: 1.65;
}

.chat-markdown :deep(p) {
    margin: 0.4rem 0;
}

.chat-markdown :deep(p:first-child) {
    margin-top: 0;
}

.chat-markdown :deep(p:last-child) {
    margin-bottom: 0;
}

.chat-markdown :deep(strong) {
    font-weight: 600;
    color: var(--color-foreground);
}

.chat-markdown :deep(em) {
    font-style: italic;
}

.chat-markdown :deep(ul),
.chat-markdown :deep(ol) {
    margin: 0.45rem 0;
    padding-left: 1.25rem;
}

.chat-markdown :deep(ul) {
    list-style: disc;
}

.chat-markdown :deep(ol) {
    list-style: decimal;
}

.chat-markdown :deep(li) {
    margin: 0.2rem 0;
}

.chat-markdown :deep(h1),
.chat-markdown :deep(h2),
.chat-markdown :deep(h3),
.chat-markdown :deep(h4) {
    margin: 0.75rem 0 0.25rem;
    font-weight: 600;
    letter-spacing: -0.01em;
    color: var(--color-foreground);
}

.chat-markdown :deep(h1) {
    font-size: 1rem;
}

.chat-markdown :deep(h2) {
    font-size: 0.925rem;
}

.chat-markdown :deep(h3),
.chat-markdown :deep(h4) {
    font-size: 0.85rem;
}

.chat-markdown :deep(code) {
    border-radius: 0.375rem;
    border: 1px solid color-mix(in srgb, var(--color-border) 70%, transparent);
    background: color-mix(
        in srgb,
        var(--color-muted-foreground) 11%,
        transparent
    );
    padding: 0.0625rem 0.3rem;
    font-family: ui-monospace, SFMono-Regular, Menlo, monospace;
    font-size: 0.72rem;
}

.chat-markdown :deep(img) {
    margin: 0.5rem 0;
    max-width: 100%;
    border: 1px solid var(--color-border);
    border-radius: 0.75rem;
}

.chat-markdown :deep(pre) {
    margin: 0.55rem 0;
    overflow-x: auto;
    border-radius: 0.75rem;
    border: 1px solid color-mix(in srgb, var(--color-border) 75%, transparent);
    background: color-mix(in srgb, var(--color-muted) 55%, transparent);
    padding: 0.65rem 0.85rem;
    line-height: 1.55;
}

.chat-markdown :deep(pre code) {
    border: 0;
    background: transparent;
    padding: 0;
}

.chat-markdown :deep(blockquote) {
    margin: 0.5rem 0;
    border-left: 3px solid
        color-mix(in srgb, var(--school-accent, #f59e0b) 65%, transparent);
    border-radius: 0 0.5rem 0.5rem 0;
    background: color-mix(
        in srgb,
        var(--school-accent, #f59e0b) 7%,
        transparent
    );
    padding: 0.4rem 0.75rem;
    opacity: 0.95;
}

.chat-markdown :deep(a) {
    color: var(--school-accent, var(--color-primary));
    text-decoration: underline;
    text-underline-offset: 2px;
}

.chat-markdown :deep(table) {
    margin: 0.55rem 0;
    display: block;
    width: fit-content;
    max-width: 100%;
    overflow-x: auto;
    border-collapse: separate;
    border-spacing: 0;
    border: 1px solid var(--color-border);
    border-radius: 0.625rem;
    white-space: nowrap;
}

.chat-markdown :deep(th) {
    background: color-mix(in srgb, var(--color-muted) 65%, transparent);
    font-weight: 600;
}

.chat-markdown :deep(th),
.chat-markdown :deep(td) {
    border-bottom: 1px solid var(--color-border);
    border-right: 1px solid var(--color-border);
    padding: 0.35rem 0.65rem;
    text-align: left;
}

.chat-markdown :deep(tr:last-child td) {
    border-bottom: 0;
}

.chat-markdown :deep(th:last-child),
.chat-markdown :deep(td:last-child) {
    border-right: 0;
}

.chat-markdown :deep(hr) {
    margin: 0.5rem 0;
    border-color: var(--color-border);
}

.chat-markdown :deep(input[type='checkbox']) {
    margin-right: 0.375rem;
    accent-color: var(--color-primary);
}
</style>
