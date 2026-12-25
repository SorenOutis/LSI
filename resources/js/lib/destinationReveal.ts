export const DESTINATION_REVEAL_STORAGE_KEY = 'creator_destination_reveal';

const isStorageAvailable = (): boolean => {
    if (typeof window === 'undefined') {
        return false;
    }

    try {
        return typeof window.sessionStorage !== 'undefined';
    } catch {
        return false;
    }
};

/** Mark the next page as the destination picked in the creator chat. */
export function markDestinationReveal(): void {
    if (!isStorageAvailable()) {
        return;
    }

    try {
        window.sessionStorage.setItem(DESTINATION_REVEAL_STORAGE_KEY, '1');
    } catch {
        // Ignore storage errors in private browsing / sandboxes.
    }
}

/** Read and clear the pending destination reveal flag. */
export function consumeDestinationReveal(): boolean {
    if (!isStorageAvailable()) {
        return false;
    }

    try {
        const marked =
            window.sessionStorage.getItem(DESTINATION_REVEAL_STORAGE_KEY) ===
            '1';

        if (marked) {
            window.sessionStorage.removeItem(DESTINATION_REVEAL_STORAGE_KEY);
        }

        return marked;
    } catch {
        return false;
    }
}
