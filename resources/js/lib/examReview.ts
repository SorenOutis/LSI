/**
 * A submitted answer entry may exist for every question, even when the
 * student left it blank. Treat the answer value as the source of truth so
 * an unanswered question never falls into the review's incorrect bucket.
 */
export const hasReviewAnswer = (answer: unknown): boolean => {
    if (answer === null || answer === undefined) return false;
    if (Array.isArray(answer)) return answer.some(hasReviewAnswer);
    if (typeof answer === 'object') {
        return Object.values(answer).some(hasReviewAnswer);
    }

    return String(answer).trim() !== '';
};
