/**
 * Slices rendered lesson content into one topic per top-level <h2> section so
 * the lesson page can reveal them one at a time with a "Next topic" stepper.
 *
 * The content is grouped by moving the rendered nodes into
 * `section.lesson-topic[data-topic-id]` wrappers; everything except the active
 * topic carries the `hidden` attribute. Grouping is idempotent: existing topic
 * wrappers are unwrapped first, so it can re-run whenever the rendered content
 * changes.
 */

export interface LessonTopic {
    id: string;
    title: string;
    /** Every heading anchor id inside the topic, for outline → topic mapping. */
    headingIds: string[];
}

const TOPIC_SELECTOR = 'section.lesson-topic[data-topic-id]';

const slugify = (text: string): string =>
    text
        .toLowerCase()
        .replace(/[^a-z0-9]+/g, '-')
        .replace(/^-+|-+$/g, '');

/**
 * Reveal every topic section (continuous reading) and return all sections.
 *
 * Phase 1 reads the whole lesson in one scroll. Topic wrappers still give
 * stable anchors and heading ids, but nothing stays hidden.
 */
export const revealAllTopics = (container: HTMLElement): HTMLElement[] => {
    const sections = Array.from(
        container.querySelectorAll<HTMLElement>(TOPIC_SELECTOR),
    );

    sections.forEach((section) => {
        section.hidden = false;
        section.classList.remove('is-entering');
    });

    return sections;
};

/**
 * Find the topic whose heading is currently at the reading position.
 *
 * The last heading that has reached `offset` pixels from the top of the
 * viewport is current. When no heading has reached it yet, the first topic
 * is current.
 */
export const topicIdAtScroll = (
    topics: LessonTopic[],
    elements: Map<string, HTMLElement>,
    offset = 140,
): string | null => {
    if (topics.length === 0) return null;

    let current = topics[0].id;

    for (const topic of topics) {
        const element = elements.get(topic.id);

        if (element && element.getBoundingClientRect().top <= offset) {
            current = topic.id;
        }
    }

    return current;
};

/**
 * Reveal the topic with `activeId` and hide the rest. Returns the revealed
 * section, or null when the container has no topics.
 */
export const applyActiveTopic = (
    container: HTMLElement,
    activeId: string,
    options: { animate?: boolean } = {},
): HTMLElement | null => {
    let active: HTMLElement | null = null;

    Array.from(container.querySelectorAll<HTMLElement>(TOPIC_SELECTOR)).forEach(
        (section) => {
            const isActive = section.dataset.topicId === activeId;

            section.hidden = !isActive;
            section.classList.remove('is-entering');

            if (isActive) {
                active = section as HTMLElement;
            }
        },
    );

    const activeSection = active as HTMLElement | null;

    if (activeSection && options.animate) {
        // Force a reflow so the entrance animation restarts on repeat visits.
        void activeSection.offsetWidth;
        activeSection.classList.add('is-entering');
    }

    return activeSection;
};

/** Undo a previous grouping so the content can be sliced again cleanly. */
const unwrapTopics = (container: HTMLElement): void => {
    container
        .querySelectorAll<HTMLElement>(TOPIC_SELECTOR)
        .forEach((section) => {
            while (section.firstChild) {
                container.insertBefore(section.firstChild, section);
            }

            container.removeChild(section);
        });
};

/**
 * Group the container's rendered content into topics. Returns at least two
 * topics or an empty array (lessons without a proper section structure fall
 * back to the plain single-page rendering).
 */
export const groupContentIntoTopics = (
    container: HTMLElement,
): LessonTopic[] => {
    unwrapTopics(container);

    const nodes = Array.from(container.childNodes);
    const boundaries: { node: ChildNode; heading: HTMLHeadingElement }[] = [];

    nodes.forEach((node) => {
        if (node.nodeType !== Node.ELEMENT_NODE) return;

        const element = node as HTMLElement;
        const heading = element.matches('h2')
            ? (element as HTMLHeadingElement)
            : (element.querySelector(
                  ':scope > h2',
              ) as HTMLHeadingElement | null);

        if (heading) {
            boundaries.push({ node, heading });
        }
    });

    if (boundaries.length < 2) {
        return [];
    }

    const topics: LessonTopic[] = [];
    const usedIds = new Set<string>();

    boundaries.forEach((boundary, index) => {
        const endNode =
            index + 1 < boundaries.length ? boundaries[index + 1].node : null;
        const slice: ChildNode[] = [];

        // Lead-in nodes before the first heading join the first topic.
        if (index === 0) {
            nodes.slice(0, nodes.indexOf(boundary.node)).forEach((node) => {
                slice.push(node);
            });
        }

        let collecting = false;

        nodes.forEach((node) => {
            if (node === boundary.node) collecting = true;
            if (node === endNode) collecting = false;
            if (collecting) slice.push(node);
        });

        const title =
            boundary.heading.textContent?.replace(/\s+/g, ' ').trim() ?? '';
        let id = boundary.heading.id || slugify(title) || `topic-${index + 1}`;

        while (usedIds.has(id)) {
            id = `${id}-${index + 1}`;
        }

        usedIds.add(id);
        boundary.heading.id = id;

        const section = document.createElement('section');
        section.className = 'lesson-topic';
        section.dataset.topicId = id;

        container.insertBefore(section, boundary.node);
        slice.forEach((node) => section.appendChild(node));

        const headingIds = Array.from(
            section.querySelectorAll<HTMLElement>('h2[id], h3[id], h4[id]'),
        ).map((heading) => heading.id);

        topics.push({ id, title, headingIds });

        if (index > 0) {
            section.hidden = true;
        }
    });

    return topics;
};
