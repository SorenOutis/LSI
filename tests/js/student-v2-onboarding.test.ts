import { readFileSync } from 'node:fs';
import { join } from 'node:path';
import { mount } from '@vue/test-utils';
import { afterEach, describe, expect, it, vi } from 'vitest';
import { nextTick } from 'vue';

const mockReducedMotion = { value: true };
const mockIsMobile = { value: false };

vi.mock('@/composables/useMobile', () => ({
    useMobile: () => ({
        isMobile: mockIsMobile,
        prefersReducedMotion: mockReducedMotion,
        isLowEndDevice: { value: false },
    }),
}));

import StudentV2WelcomeModal from '@/components/onboarding/StudentV2WelcomeModal.vue';

describe('StudentV2WelcomeModal', () => {
    afterEach(() => {
        document.body.innerHTML = '';
        mockReducedMotion.value = true;
        mockIsMobile.value = false;
    });

    it('renders the concise 3-slide welcome overview on Dashboard without the Study stepper or Echo chats', async () => {
        const wrapper = mount(StudentV2WelcomeModal, {
            attachTo: document.body,
            props: { open: true, mode: 'welcome', userName: 'sample student' },
        });
        await nextTick();

        const modal = () =>
            document.querySelector('[data-testid="student-v2-welcome-modal"]');

        const assertNoEchoChat = () => {
            expect(modal()?.textContent).not.toContain('Explain with Echo');
            expect(modal()?.textContent).not.toContain('/chats');
        };

        // Slide 1: Apple-style Welcome cover with screenshot preview
        expect(modal()).not.toBeNull();
        expect(modal()?.textContent).toContain('Welcome to LSI, Sample');
        expect(
            document.querySelector('[data-testid="v2-cover-mascot"]'),
        ).not.toBeNull();
        expect(
            document.querySelector('[data-testid="v2-cover-screenshot"]'),
        ).not.toBeNull();
        expect(
            document.querySelector('[data-testid="v2-demo-cursor"]'),
        ).toBeNull();
        assertNoEchoChat();

        // Slide 2: Clean Study Hub overview (no 4-step tutorial stepper on Dashboard)
        document
            .querySelector<HTMLButtonElement>('[data-testid="v2-welcome-next"]')
            ?.click();
        await nextTick();
        expect(modal()?.textContent).toContain('Your new daily Study Hub');
        expect(
            document.querySelector('[data-testid="v2-study-flow-steps"]'),
        ).toBeNull();
        assertNoEchoChat();

        // Slide 3: Exams & Grades + Open Study CTA
        document
            .querySelector<HTMLButtonElement>('[data-testid="v2-welcome-next"]')
            ?.click();
        await nextTick();
        expect(modal()?.textContent).toContain('Richer exams, live grades');
        assertNoEchoChat();

        document
            .querySelector<HTMLButtonElement>(
                '[data-testid="v2-welcome-explore-study"]',
            )
            ?.click();
        await nextTick();
        expect(wrapper.emitted('exploreStudy')).toHaveLength(1);

        wrapper.unmount();
    });

    it('renders the contextual 3-slide Study onboarding on /study with the 4-step screenshot flow', async () => {
        const wrapper = mount(StudentV2WelcomeModal, {
            attachTo: document.body,
            props: { open: true, mode: 'study', userName: 'Yizz' },
        });
        await nextTick();

        const modal = () =>
            document.querySelector('[data-testid="student-v2-welcome-modal"]');

        // Slide 1: 4-step Study Flow with real screenshots
        expect(modal()?.textContent).toContain('How Study works, step by step');
        expect(
            document.querySelector('[data-testid="v2-study-flow-steps"]'),
        ).not.toBeNull();
        expect(
            document
                .querySelector<HTMLImageElement>(
                    '[data-testid="v2-study-flow-image"]',
                )
                ?.getAttribute('src'),
        ).toBe('/images/onboarding/study-hub.png');

        document
            .querySelector<HTMLButtonElement>(
                '[data-testid="v2-study-flow-step-deck"]',
            )
            ?.click();
        await nextTick();
        expect(
            document
                .querySelector<HTMLImageElement>(
                    '[data-testid="v2-study-flow-image"]',
                )
                ?.getAttribute('src'),
        ).toBe('/images/onboarding/study-deck.png');

        document
            .querySelector<HTMLButtonElement>(
                '[data-testid="v2-study-flow-step-review"]',
            )
            ?.click();
        await nextTick();
        expect(
            document
                .querySelector<HTMLImageElement>(
                    '[data-testid="v2-study-flow-image"]',
                )
                ?.getAttribute('src'),
        ).toBe('/images/onboarding/study-session.png');

        document
            .querySelector<HTMLButtonElement>(
                '[data-testid="v2-study-flow-step-practice"]',
            )
            ?.click();
        await nextTick();
        expect(
            document
                .querySelector<HTMLImageElement>(
                    '[data-testid="v2-study-flow-image"]',
                )
                ?.getAttribute('src'),
        ).toBe('/images/onboarding/study-practice.png');

        // Slide 2: Interactive 3D Flashcard
        document
            .querySelector<HTMLButtonElement>('[data-testid="v2-welcome-next"]')
            ?.click();
        await nextTick();
        expect(modal()?.textContent).toContain('Flashcards that adapt to you');
        document
            .querySelector<HTMLButtonElement>(
                '[data-testid="v2-demo-flip-card"]',
            )
            ?.click();
        await nextTick();

        // Slide 3: Practice Drills + Start studying finish CTA (no Open Study button)
        document
            .querySelector<HTMLButtonElement>('[data-testid="v2-welcome-next"]')
            ?.click();
        await nextTick();
        expect(modal()?.textContent).toContain(
            'Practice without schedule risk',
        );
        expect(
            document.querySelector('[data-testid="v2-welcome-explore-study"]'),
        ).toBeNull();

        const doneBtn = document.querySelector<HTMLButtonElement>(
            '[data-testid="v2-welcome-done"]',
        );
        expect(doneBtn?.textContent).toContain('Start studying');
        doneBtn?.click();
        await nextTick();
        expect(wrapper.emitted('finish')).toHaveLength(1);

        wrapper.unmount();
    });

    it('renders the scripted realtime pointer when motion is enabled and yields on user interaction', async () => {
        mockReducedMotion.value = false;
        const wrapper = mount(StudentV2WelcomeModal, {
            attachTo: document.body,
            props: { open: true, mode: 'study', userName: 'Yizz' },
        });
        await nextTick();

        expect(
            document.querySelector('[data-testid="v2-demo-cursor"]'),
        ).not.toBeNull();

        // Advance to Slide 2 (Flashcards) and click card -> cursor yields immediately
        document
            .querySelector<HTMLButtonElement>('[data-testid="v2-welcome-next"]')
            ?.click();
        await nextTick();

        expect(
            document.querySelector('[data-testid="v2-demo-cursor"]'),
        ).not.toBeNull();

        document
            .querySelector<HTMLButtonElement>(
                '[data-testid="v2-demo-flip-card"]',
            )
            ?.click();
        await nextTick();

        expect(
            document.querySelector('[data-testid="v2-demo-cursor"]'),
        ).toBeNull();

        wrapper.unmount();
    });

    it('gates Explain with Echo behind studentPageControls.pages.chats in Study Session & Practice', () => {
        for (const rel of [
            'resources/js/pages/Study/Session.vue',
            'resources/js/pages/Study/Practice.vue',
        ]) {
            const src = readFileSync(join(process.cwd(), rel), 'utf8');
            expect(src, rel).toContain('canExplainWithEcho');
            expect(src, rel).toContain("pages?.chats?.mode !== 'disabled'");
        }
    });
});
