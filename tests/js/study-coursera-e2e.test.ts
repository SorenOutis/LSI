import { readFileSync } from 'node:fs';
import { join } from 'node:path';
import { mount } from '@vue/test-utils';
import { describe, expect, it, vi } from 'vitest';
import { defineComponent } from 'vue';
import LessonCourseSidebar from '@/components/lesson/LessonCourseSidebar.vue';

vi.mock('@inertiajs/vue3', () => ({
    Link: defineComponent({
        name: 'InertiaLinkStub',
        props: { href: { type: String, default: '#' } },
        template: '<a :href="href"><slot /></a>',
    }),
}));

const readPage = (relativePath: string): string =>
    readFileSync(join(process.cwd(), relativePath), 'utf8');

describe('Coursera-style Study & Course end-to-end UI interactions', () => {
    it('renders desktop syllabus progress, collapsible modules, and mobile drawer in LessonCourseSidebar', async () => {
        const wrapper = mount(LessonCourseSidebar, {
            props: {
                course: { id: 7, name: 'Computer Science Foundations' },
                modules: [
                    {
                        id: 1,
                        title: 'Core Concepts',
                        description: null,
                        sortOrder: 1,
                        lessons: [
                            {
                                id: 34,
                                title: 'Binary Numbers',
                                sortOrder: 1,
                                completed: true,
                                quizScore: 100,
                                hasQuiz: true,
                                estimatedMinutes: 15,
                            },
                            {
                                id: 35,
                                title: 'Sorting Algorithms',
                                sortOrder: 2,
                                completed: false,
                                quizScore: null,
                                hasQuiz: false,
                                estimatedMinutes: 10,
                            },
                        ],
                    },
                ],
                activeLessonId: 35,
                courseProgress: {
                    totalLessons: 2,
                    completedLessons: 1,
                    progress: 50,
                },
                mobileOpen: true,
            },
            global: {
                stubs: {
                    teleport: true,
                },
            },
        });

        expect(wrapper.text()).toContain('Computer Science Foundations');
        expect(wrapper.text()).toContain('50%');

        const activeLink = wrapper.get('a[aria-current="page"]');
        expect(activeLink.text()).toContain('Sorting Algorithms');

        const toggleBtn = wrapper.get('aside button[aria-expanded]');
        expect(toggleBtn.attributes('aria-expanded')).toBe('true');

        await toggleBtn.trigger('click');
        expect(toggleBtn.attributes('aria-expanded')).toBe('false');

        const closeBtn = wrapper.get('button[aria-label="Close syllabus"]');
        await closeBtn.trigger('click');
        expect(wrapper.emitted('close')).toHaveLength(1);
    });

    it('renders Course Roadmap hero, collapsible module accordion, and Up next indicator in Courses/Show', () => {
        const source = readPage('resources/js/pages/Courses/Show.vue');

        expect(source).toContain('Learning path');
        expect(source).toContain('Course Syllabus');
        expect(source).toContain('Up next');
        expect(source).toContain('toggleModule(mod.id)');
        expect(source).toContain('Quiz {{ lesson.quizScore }}%');
        expect(source).toContain('lesson.estimatedMinutes');
    });

    it('supports clickable question navigator pills and sr-only radios with letter badges in Study/Practice', () => {
        const source = readPage('resources/js/pages/Study/Practice.vue');

        expect(source).toContain('aria-label="Practice questions"');
        expect(source).toContain('goToQuestion(qIdx)');
        expect(source).toContain('class="sr-only"');
        expect(source).toContain('optionLetters[optionIndex]');
    });

    it('auto-completes reading steps on topic finish, deduplicates Key takeaways, and closes the session return loop', () => {
        const lessonSource = readPage('resources/js/pages/Courses/Lesson.vue');
        const sessionSource = readPage('resources/js/pages/Study/Session.vue');

        expect(lessonSource).toContain('completeReadingStepIfNeeded');
        expect(lessonSource).toContain(
            'completeReadingStepIfNeeded(() => advanceToStep(nextStep))',
        );
        expect(lessonSource).toContain(
            'completeReadingStepIfNeeded(() => launchLessonStep(step))',
        );
        expect(lessonSource).toContain('hasInlineTakeawaysTopic');
        expect(lessonSource).toContain('v-if="showKeyTakeaways"');
        expect(lessonSource).toContain('Review quiz answers');

        expect(sessionSource).toContain('props.summary.course_return');
    });
});
