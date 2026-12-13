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

/**
 * Remove the lead sentence from the first paragraph so the reading does not
 * repeat what the page already shows above it. Other paragraphs stay intact.
 */
export const removeIntroSentenceFromHtml = (
    html: string,
    sentence: string,
): string => {
    if (sentence === '') {
        return html;
    }

    const match = html.match(/<p[^>]*>[\s\S]*?<\/p>/i);

    if (match === null || match.index === undefined) {
        return html;
    }

    const block = match[0];
    const inner = block.replace(/^<p[^>]*>/i, '').replace(/<\/p>$/i, '');

    if (!plainText(inner).startsWith(sentence)) {
        return html;
    }

    const at = inner.indexOf(sentence);

    if (at === -1) {
        return html;
    }

    const cleaned = inner.slice(0, at) + inner.slice(at + sentence.length);
    const newBlock = block.replace(inner, cleaned);

    return (
        html.slice(0, match.index) +
        newBlock +
        html.slice(match.index + block.length)
    );
};
