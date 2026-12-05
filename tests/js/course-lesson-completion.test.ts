import { readFileSync } from 'node:fs';
import { join } from 'node:path';
import { describe, expect, it } from 'vitest';

const lesson = readFileSync(
    join(process.cwd(), 'resources/js/pages/Courses/Lesson.vue'),
    'utf8',
);

describe('course lesson completion summary', () => {
    it('avoids duplicate confirmation on completed quiz lessons', () => {
        expect(lesson).toContain('v-if="userProgress.completed && !quiz"');
        expect(lesson).toMatch(
            /v-if="\s*quizResult &&\s*showResult &&\s*!userProgress\.completed\s*"/,
        );
        expect(lesson).not.toContain('<!-- Already Completed -->');
    });

    it('shows the lesson time estimate only once in the header', () => {
        expect(lesson).not.toContain('md:hidden');
    });
});
