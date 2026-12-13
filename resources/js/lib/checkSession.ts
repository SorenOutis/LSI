export interface CheckOption {
    text: string;
}

export interface CheckQuestion {
    id: number;
    type: string;
    type_label: string;
    front: string;
    options: CheckOption[] | null;
}

export interface CheckPick {
    picked: number;
    correct: boolean;
    correctIndex: number;
    explanation: string | null;
}

export const CHECK_HINT_COST_XP = 10;

/** One random wrong option to strike, excluding picked and struck options. */
export const pickHintOption = (
    correctIndex: number,
    optionCount: number,
    pickedIndex: number | null,
    struckIndexes: number[],
    random: () => number = Math.random,
): number | null => {
    const candidates: number[] = [];

    for (let i = 0; i < optionCount; i++) {
        if (i === correctIndex) {
            continue;
        }

        if (pickedIndex === i) {
            continue;
        }

        if (struckIndexes.includes(i)) {
            continue;
        }

        candidates.push(i);
    }

    if (candidates.length === 0) {
        return null;
    }

    const index = Math.floor(random() * candidates.length);

    return candidates[Math.min(index, candidates.length - 1)];
};

/** Best run of correct answers in order. */
export const bestStreak = (picks: boolean[]): number => {
    let best = 0;
    let run = 0;

    for (const pick of picks) {
        run = pick ? run + 1 : 0;
        best = Math.max(best, run);
    }

    return best;
};

/** Current run of correct answers at the end. */
export const streakTail = (picks: boolean[]): number => {
    let run = 0;

    for (let i = picks.length - 1; i >= 0; i--) {
        if (!picks[i]) {
            break;
        }

        run++;
    }

    return run;
};

export const formatCheckDuration = (seconds: number): string => {
    const total = Math.max(0, Math.floor(seconds));
    const minutes = Math.floor(total / 60);
    const rest = total % 60;

    return `${minutes}:${String(rest).padStart(2, '0')}`;
};

export const checkVerdict = (correct: number, total: number): string => {
    if (total === 0) {
        return 'No questions';
    }

    if (correct === total) {
        return 'Perfect run';
    }

    const percent = Math.round((correct / total) * 100);

    if (percent >= 80) {
        return 'Strong finish';
    }

    if (percent >= 60) {
        return 'Good effort';
    }

    return 'Keep practicing';
};

export interface CheckSubmission {
    correct: number;
    total: number;
    accuracy: number;
    bestStreak: number;
    hintsUsed: number;
    durationSeconds: number;
    verdict: string;
    durationLabel: string;
}

export const summarizeCheck = (
    picks: boolean[],
    hintsUsed: number,
    durationSeconds: number,
): CheckSubmission => {
    const total = picks.length;
    const correct = picks.filter(Boolean).length;

    return {
        correct,
        total,
        accuracy: total > 0 ? Math.round((correct / total) * 100) : 0,
        bestStreak: bestStreak(picks),
        hintsUsed,
        durationSeconds: Math.max(0, Math.floor(durationSeconds)),
        verdict: checkVerdict(correct, total),
        durationLabel: formatCheckDuration(durationSeconds),
    };
};
