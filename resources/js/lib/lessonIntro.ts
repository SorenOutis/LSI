const decodeEntities = (value: string): string =>
    value
        .replace(/&amp;/g, '&')
        .replace(/&lt;/g, '<')
        .replace(/&gt;/g, '>')
        .replace(/&quot;/g, '"')
        .replace(/&#0?39;/g, "'")
        .replace(/&nbsp;/g, ' ');

const plainText = (html: string): string =>
    decodeEntities(
        html
            .replace(/<br\s*\/?>/gi, ' ')
            .replace(/<[^>]+>/g, ' ')
            .replace(/\s+/g, ' '),
    ).trim();

const firstSentence = (text: string): string => {
    const match = text.match(/^.*?[.!?](?=\s|$)/);

    return (match?.[0] ?? text).trim();
};

/**
 * Take the opening sentence of the first real paragraph. Lesson authors write
 * this as the lead, so the page can show it above the reading without adding
 * a separate summary column.
 */
export const lessonIntroFromHtml = (
    html: string,
    maxLength = 320,
): string | null => {
    const paragraphs = [...html.matchAll(/<p[^>]*>([\s\S]*?)<\/p>/gi)];

    let source = '';

    for (const paragraph of paragraphs) {
        const text = plainText(paragraph[1]);

        if (text !== '') {
            source = text;

            break;
        }
    }

    if (source === '') {
        const hasBlockMarkup =
            /<(h[1-6]|div|ul|ol|table|blockquote|pre)\b/i.test(html);

        if (hasBlockMarkup) {
            return null;
        }

        source = plainText(html);
    }

    const sentence = firstSentence(source);

    if (sentence === '') {
        return null;
    }

    if (sentence.length <= maxLength) {
        return sentence;
    }

    const cut = sentence.slice(0, maxLength);
    const lastSpace = cut.lastIndexOf(' ');

    return `${(lastSpace > 0 ? cut.slice(0, lastSpace) : cut).trim()}…`;
};
