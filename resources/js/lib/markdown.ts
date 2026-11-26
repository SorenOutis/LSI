import DOMPurify from 'dompurify';
import { marked } from 'marked';

/**
 * Render AI chat responses as sanitized HTML.
 *
 * marked parses the markdown (GFM: tables, strikethrough, task lists) and
 * DOMPurify strips anything dangerous (scripts, inline handlers, unknown
 * protocols) before it ever reaches v-html.
 */

marked.setOptions({
    breaks: true, // single newlines become <br> — chat messages are multi-line
    gfm: true,
});

// Open external links in a new tab instead of navigating away from the app,
// while letting internal app links (/assignments, /activities, etc.) navigate directly.
DOMPurify.addHook('afterSanitizeAttributes', (node) => {
    if (node.tagName === 'A') {
        const href = node.getAttribute('href') || '';
        if (href.startsWith('/')) {
            node.removeAttribute('target');
            node.removeAttribute('rel');
        } else {
            node.setAttribute('target', '_blank');
            node.setAttribute('rel', 'noopener noreferrer');
        }
    }
});

const escapeHtml = (text: string): string =>
    text
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;')
        .replace(/'/g, '&#039;')
        .replace(/\n/g, '<br>');

const closeDanglingFence = (text: string): string => {
    const matches = text.match(/```/g);
    if (matches && matches.length % 2 === 1) {
        return `${text}\n\`\`\``;
    }
    return text;
};

export function renderMarkdown(text: string, streaming = false): string {
    const raw = streaming ? closeDanglingFence(text ?? '') : (text ?? '');

    // SSR / no-DOM fallback: emit plain escaped text; hydration swaps in the
    // rendered markdown on the client.
    if (typeof window === 'undefined') {
        return escapeHtml(raw);
    }

    const html = marked.parse(raw, { async: false });

    return DOMPurify.sanitize(html as string);
}
