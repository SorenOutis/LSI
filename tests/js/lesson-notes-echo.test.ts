import { readFileSync } from 'node:fs';
import { join } from 'node:path';
import { describe, expect, it } from 'vitest';

const lessonPage = readFileSync(
    join(process.cwd(), 'resources/js/pages/Courses/Lesson.vue'),
    'utf8',
);

const prose = readFileSync(
    join(process.cwd(), 'resources/js/components/lesson/LessonProse.vue'),
    'utf8',
);

describe('lesson notes and Ask Echo in the flow', () => {
    it('shows an inline Your notes section in continuous reading', () => {
        expect(lessonPage).toContain('data-testid="lesson-inline-notes"');
        expect(lessonPage).toContain('data-testid="lesson-inline-note"');
        expect(lessonPage).toContain('data-testid="lesson-inline-note-save"');
        expect(lessonPage).toContain('Your notes');
        expect(lessonPage).toContain('topics.length > 1');
    });

    it('saves inline notes with the same note route', () => {
        expect(lessonPage).toContain('saveNote(activeItem)');
        expect(lessonPage).toContain('noteDraftFor(activeItem)');
    });

    it('adds a floating Notes pill that focuses the inline notes', () => {
        expect(lessonPage).toContain('data-testid="lesson-notes-pill"');
        expect(lessonPage).toContain('focusInlineNotes');
        expect(lessonPage).toContain('lesson-inline-note');
    });

    it('adds an Ask Echo button at each topic heading', () => {
        expect(lessonPage).toContain('lesson-ask-echo-heading');
        expect(lessonPage).toContain("section.querySelector('h2')");
        expect(lessonPage).toContain('enhanceHeadingEchoButtons');
    });

    it('asks Echo through the same explain route and shows the answer', () => {
        expect(lessonPage).toContain('askEcho(activeItem.value');
        expect(lessonPage).toContain("toolTab.value = 'echo'");
        expect(lessonPage).toContain('data-testid="lesson-echo-answer"');
    });

    it('styles the heading Ask Echo button in prose', () => {
        expect(prose).toContain('lesson-ask-echo-h');
    });

    it('keeps the footer study tools as the answer surface', () => {
        expect(lessonPage).toContain('data-testid="lesson-study-tools"');
        expect(lessonPage).toContain('data-testid="lesson-ask-echo"');
    });

    it('shows only one notes box in continuous reading', () => {
        expect(lessonPage).toContain('const showInlineNotes = computed(');
        expect(lessonPage).toContain(
            "{ key: 'notes', label: 'Notes', show: !showInlineNotes.value }",
        );
        expect(lessonPage).toContain('!showInlineNotes');
        expect(lessonPage).toContain('data-testid="lesson-item-note"');
    });

    it('scrolls to the Echo answer when Echo finishes', () => {
        expect(lessonPage).toContain(
            'const askEcho = (item: LessonItemData): Promise<void>',
        );
        expect(lessonPage).toContain('void askEcho(activeItem.value).then(');
        expect(lessonPage).toContain('await nextTick()');
        expect(lessonPage).not.toContain('900');
    });
});
