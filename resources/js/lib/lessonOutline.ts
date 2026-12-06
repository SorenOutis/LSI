export interface LessonOutlineHeading {
    id: string;
    text: string;
    level: number;
}

const decodeEntities = (value: string): string =>
    value
        .replace(/&amp;/g, '&')
        .replace(/&lt;/g, '<')
        .replace(/&gt;/g, '>')
        .replace(/&quot;/g, '"')
        .replace(/&#0?39;/g, "'")
        .replace(/&nbsp;/g, ' ');

/**
 * Extract the lesson outline (h2–h4 headings with anchor ids) from canonical
 * lesson HTML. Used for the "In this lesson" rail and the mobile contents
 * list.
 */
export const extractLessonOutline = (html: string): LessonOutlineHeading[] => {
    const headings: LessonOutlineHeading[] = [];
    const pattern = /<h([2-4])[^>]*\bid="([^"]+)"[^>]*>([\s\S]*?)<\/h\1>/gi;

    let match: RegExpExecArray | null;

    while ((match = pattern.exec(html)) !== null) {
        const text = decodeEntities(match[3].replace(/<[^>]+>/g, '')).trim();

        if (text !== '') {
            headings.push({ level: Number(match[1]), id: match[2], text });
        }
    }

    return headings;
};
