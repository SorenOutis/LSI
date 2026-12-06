import DOMPurify from 'dompurify';

const escapeHtml = (value: string): string =>
    value
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;')
        .replace(/'/g, '&#039;');

/** Sanitize the administrator-authored HTML intentionally rendered by lessons. */
export const sanitizeRichHtml = (value: string): string => {
    if (typeof window === 'undefined') return escapeHtml(value);

    return DOMPurify.sanitize(value, {
        USE_PROFILES: { html: true },
        FORBID_TAGS: [
            'script',
            'style',
            'iframe',
            'object',
            'embed',
            'form',
            'input',
            'button',
        ],
        FORBID_ATTR: ['style'],
    });
};

/**
 * Lesson pages render the lesson title as the page heading, while legacy bodies
 * often repeat it as their first heading. Drop matching headings so it reads once.
 */
export const stripRepeatedLessonTitle = (
    html: string,
    title: string,
): string => {
    const normalizedTitle = title.trim().toLowerCase();

    if (normalizedTitle === '') {
        return html;
    }

    return html.replace(
        /<(h1|h2|h3)[^>]*>([\s\S]*?)<\/\1>/gi,
        (heading: string, _tag: string, inner: string) => {
            const text = inner
                .replace(/<[^>]+>/g, ' ')
                .replace(/&lt;/gi, '<')
                .replace(/&gt;/gi, '>')
                .replace(/&quot;/gi, '"')
                .replace(/&#0?39;/g, "'")
                .replace(/&nbsp;/gi, ' ')
                .replace(/&amp;/gi, '&')
                .replace(/\s+/g, ' ')
                .trim()
                .toLowerCase();

            return text === normalizedTitle ? '' : heading;
        },
    );
};

/** QR SVG comes from Fortify, but still crosses a v-html sink. */
export const sanitizeSvg = (value: string): string => {
    if (typeof window === 'undefined') return '';

    return DOMPurify.sanitize(value, {
        USE_PROFILES: { svg: true, svgFilters: true },
        FORBID_TAGS: ['script', 'foreignObject', 'foreignobject'],
        FORBID_ATTR: ['onload', 'onclick', 'onerror'],
    });
};
