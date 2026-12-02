export type AdSettings = {
    /** True only on pages App\Support\AdPolicy allows (public marketing pages). */
    enabled: boolean;
    /** AdSense publisher id, e.g. ca-pub-0000000000000000. Empty when unset. */
    client: string;
    /** Default ad unit id for manual slots. Empty when unset. */
    slot: string;
};
