import { mount } from '@vue/test-utils';
import { describe, expect, it } from 'vitest';
import { defineComponent, h } from 'vue';
import StudentExperiencePreview from '@/components/welcome/StudentExperiencePreview.vue';

const LinkStub = defineComponent({
    props: { href: { type: String, default: '#' } },
    setup(props, { slots }) {
        return () => h('a', { href: props.href }, slots.default?.());
    },
});

const mountPreview = (extraProps: Record<string, unknown> = {}) =>
    mount(StudentExperiencePreview, {
        props: {
            dashboard: () => '/dashboard',
            register: () => '/register',
            courseAccessPriceLabel: '₱499',
            prefersReducedMotion: true,
            ...extraProps,
        },
        global: {
            stubs: {
                Link: LinkStub,
            },
        },
    });

describe('StudentExperiencePreview', () => {
    it('renders accessible tablist and keeps inactive panels hidden until found', () => {
        const wrapper = mountPreview();

        const tablist = wrapper.find('[role="tablist"]');
        expect(tablist.exists()).toBe(true);
        expect(wrapper.findAll('[role="tab"]')).toHaveLength(3);
        expect(wrapper.findAll('[role="tabpanel"]')).toHaveLength(3);

        expect(
            wrapper
                .find('[data-testid="student-preview-panel-courses"]')
                .attributes('hidden'),
        ).toBeUndefined();
        expect(
            wrapper
                .find('[data-testid="student-preview-panel-exam"]')
                .attributes('hidden'),
        ).toBeDefined();
        expect(
            wrapper
                .find('[data-testid="student-preview-panel-recall"]')
                .attributes('hidden'),
        ).toBeDefined();

        wrapper.unmount();
    });

    it('lets visitors select a course and updates the Module 1 preview bar', async () => {
        const wrapper = mountPreview({
            courses: [
                {
                    id: 1,
                    name: 'Course Alpha',
                    description: 'First course',
                    modulesCount: 3,
                    lessonsCount: 9,
                    firstModuleTitle: 'Intro Module',
                    certificateEnabled: true,
                },
                {
                    id: 2,
                    name: 'Course Beta',
                    description: 'Second course',
                    modulesCount: 4,
                    lessonsCount: 12,
                    firstModuleTitle: 'Beta Foundations',
                    certificateEnabled: true,
                },
            ],
        });

        expect(
            wrapper.find('[data-testid="student-course-selected-bar"]').text(),
        ).toContain('Intro Module');

        await wrapper.findAll('.card-trigger')[1].trigger('click');

        expect(
            wrapper.find('[data-testid="student-course-selected-bar"]').text(),
        ).toContain('Beta Foundations');

        wrapper.unmount();
    });

    it('gives instant feedback on the interactive exam preview', async () => {
        const wrapper = mountPreview();

        await wrapper
            .find('[data-testid="student-preview-tab-exam"]')
            .trigger('click');

        await wrapper.find('[data-testid="exam-option-1nf"] input').setValue();
        expect(
            wrapper.find('[data-testid="exam-feedback-banner"]').text(),
        ).toContain('Not quite');

        await wrapper.find('[data-testid="exam-option-3nf"] input').setValue();
        expect(
            wrapper.find('[data-testid="exam-feedback-banner"]').text(),
        ).toContain('+25 XP');

        wrapper.unmount();
    });

    it('flips the flashcard and tracks daily recall progress', async () => {
        const wrapper = mountPreview();

        await wrapper
            .find('[data-testid="student-preview-tab-recall"]')
            .trigger('click');

        const cardBtn = wrapper.find('[data-testid="recall-flashcard-btn"]');
        expect(cardBtn.text()).toContain('Prompt');

        await cardBtn.trigger('click');
        expect(cardBtn.text()).toContain('Answer');

        await wrapper.find('[data-testid="recall-rate-good"]').trigger('click');
        expect(
            wrapper.find('[data-testid="recall-progress-pill"]').text(),
        ).toContain('1 / 10 cards today');

        wrapper.unmount();
    });

    it('contains no em-dashes in rendered copy', () => {
        const wrapper = mountPreview();
        expect(wrapper.text()).not.toContain('—');
        wrapper.unmount();
    });
});
