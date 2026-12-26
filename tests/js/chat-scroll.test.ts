import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import { describe, expect, it } from 'vitest';
import { renderMarkdown } from '@/lib/markdown';

const chatsVue = readFileSync(
    resolve(process.cwd(), 'resources/js/pages/Chats.vue'),
    'utf8',
);
const floatingWidgetVue = readFileSync(
    resolve(process.cwd(), 'resources/js/components/FloatingWidget.vue'),
    'utf8',
);

describe('chat scroll containment', () => {
    it('prevents Lenis from hijacking wheel scrolling in Chats.vue', () => {
        expect(chatsVue).toMatch(
            /data-testid="chat-workspace"[\s\S]{0,120}data-lenis-prevent/,
        );
        expect(chatsVue).toMatch(
            /ref="scrollContainer"[\s\S]{0,160}data-lenis-prevent[\s\S]{0,200}overflow-y-auto overscroll-contain/,
        );
        expect(chatsVue).toMatch(
            /data-lenis-prevent[\s\S]{0,80}min-h-0 flex-1 overflow-y-auto overscroll-contain p-4/,
        );
    });

    it('scrolls to the latest message on mount, session switch, and via the jump button', () => {
        expect(chatsVue).toMatch(
            /if \(messages\.value\.length > 0\) \{\s*void scrollToBottom\(\);/,
        );
        expect(chatsVue).not.toMatch(
            /if \(messages\.value\.length === 0\) \{\s*scrollToBottom\(\);/,
        );
        expect(chatsVue).toMatch(
            /watch\(\s*\(\) => props\.activeSession,[\s\S]{0,600}void scrollToBottom\(\)/,
        );
        expect(chatsVue).toContain('data-testid="chat-scroll-to-bottom"');
        expect(chatsVue).toContain('@scroll="handleScroll"');
    });

    it('reserves safe-area bottom clearance above the mobile nav in Chats.vue', () => {
        expect(chatsVue).toContain(
            'h-[calc(100dvh-9.25rem-env(safe-area-inset-bottom,0px))]',
        );
        expect(chatsVue).toContain('md:h-[calc(100dvh-6.5rem)]');
    });

    it('prevents Lenis from hijacking wheel scrolling in FloatingWidget.vue', () => {
        expect(floatingWidgetVue).toMatch(
            /ref="scrollContainer"[\s\S]{0,160}data-lenis-prevent[\s\S]{0,200}overflow-y-auto overscroll-contain/,
        );
        expect(floatingWidgetVue).toMatch(
            /data-lenis-prevent[\s\S]{0,120}max-h-36 scrollbar-thin flex-col-reverse overflow-y-auto/,
        );
    });

    it('keeps mobile chat header, composer, and action row clean', () => {
        expect(chatsVue).toContain('composerPlaceholder');
        expect(chatsVue).toContain("'Message Echo...'");
        expect(chatsVue).toContain('rows="1"');
        expect(chatsVue).toContain(
            'hidden truncate text-[11px] text-muted-foreground sm:block',
        );
        expect(chatsVue).toContain('data-chat-action');
    });

    it('renders internal chat links as new-tab action pill buttons', () => {
        const html = renderMarkdown('[Open Certificates](/study/certificates)');
        expect(html).toContain('class="chat-action-link"');
        expect(html).toContain('href="/study/certificates"');
        expect(html).toContain('target="_blank"');
        expect(html).toContain('rel="noopener noreferrer"');
        expect(html).toContain('>Open Certificates</a>');
    });
});
