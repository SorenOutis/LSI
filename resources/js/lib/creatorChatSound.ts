/**
 * Lightweight iPhone iMessage-inspired synthesized sound effects using Web Audio API.
 * Zero external audio files, zero network latency, graceful no-op when audio is
 * unavailable or blocked by browser autoplay policy.
 */

let sharedCtx: AudioContext | null = null;

const getAudioContext = (): AudioContext | null => {
    if (typeof window === 'undefined') {
        return null;
    }

    const AudioCtx =
        window.AudioContext ??
        (window as unknown as { webkitAudioContext?: typeof AudioContext })
            .webkitAudioContext;

    if (!AudioCtx) {
        return null;
    }

    if (!sharedCtx) {
        try {
            sharedCtx = new AudioCtx();
        } catch {
            return null;
        }
    }

    if (sharedCtx.state === 'suspended') {
        sharedCtx.resume().catch(() => {
            // Browser requires a user gesture before audio unlocks.
        });
    }

    return sharedCtx;
};

/** Unlock/resume Web Audio on a user gesture. */
export const unlockCreatorChatAudio = (): void => {
    getAudioContext();
};

const triggerHaptic = (ms: number): void => {
    if (
        typeof navigator === 'undefined' ||
        typeof navigator.vibrate !== 'function'
    ) {
        return;
    }

    const activation = (
        navigator as Navigator & {
            userActivation?: { hasBeenActive?: boolean };
        }
    ).userActivation;

    if (activation && !activation.hasBeenActive) {
        return;
    }

    navigator.vibrate(ms);
};

/**
 * Soft iMessage-like incoming bubble "pop" with a subtle harmonic lift.
 * Slight pitch drift per bubble keeps consecutive messages feeling organic.
 */
export const playIncomingMessagePop = (bubbleIndex = 0): void => {
    const ctx = getAudioContext();

    if (!ctx || ctx.state !== 'running') {
        return;
    }

    const now = ctx.currentTime;
    // Gentle ascending pitch variation across consecutive messages.
    const drift = 1 + Math.min(bubbleIndex, 5) * 0.015;

    // 1. Soft wooden/glass fundamental pop
    const osc1 = ctx.createOscillator();
    const gain1 = ctx.createGain();
    osc1.type = 'sine';
    osc1.frequency.setValueAtTime(520 * drift, now);
    osc1.frequency.exponentialRampToValueAtTime(780 * drift, now + 0.055);

    gain1.gain.setValueAtTime(0.0001, now);
    gain1.gain.linearRampToValueAtTime(0.065, now + 0.008);
    gain1.gain.exponentialRampToValueAtTime(0.0001, now + 0.14);

    osc1.connect(gain1);
    gain1.connect(ctx.destination);
    osc1.start(now);
    osc1.stop(now + 0.15);

    // 2. Airy overtone shimmer (gives that crisp iOS glass feel)
    const osc2 = ctx.createOscillator();
    const gain2 = ctx.createGain();
    osc2.type = 'triangle';
    osc2.frequency.setValueAtTime(1040 * drift, now + 0.015);
    osc2.frequency.exponentialRampToValueAtTime(1320 * drift, now + 0.075);

    gain2.gain.setValueAtTime(0.0001, now + 0.015);
    gain2.gain.linearRampToValueAtTime(0.022, now + 0.025);
    gain2.gain.exponentialRampToValueAtTime(0.0001, now + 0.13);

    osc2.connect(gain2);
    gain2.connect(ctx.destination);
    osc2.start(now + 0.015);
    osc2.stop(now + 0.14);

    triggerHaptic(8);
};

/**
 * Warm, subtle iOS-style completion chord when tapping "Tap anywhere to start".
 */
export const playStartChime = (): void => {
    const ctx = getAudioContext();

    if (!ctx || ctx.state !== 'running') {
        return;
    }

    const now = ctx.currentTime;
    const notes = [523.25, 659.25, 783.99]; // C5, E5, G5

    notes.forEach((freq, idx) => {
        const start = now + idx * 0.045;
        const osc = ctx.createOscillator();
        const gain = ctx.createGain();

        osc.type = 'sine';
        osc.frequency.setValueAtTime(freq, start);

        gain.gain.setValueAtTime(0.0001, start);
        gain.gain.linearRampToValueAtTime(0.042, start + 0.012);
        gain.gain.exponentialRampToValueAtTime(0.0001, start + 0.24);

        osc.connect(gain);
        gain.connect(ctx.destination);
        osc.start(start);
        osc.stop(start + 0.25);
    });

    triggerHaptic(12);
};
