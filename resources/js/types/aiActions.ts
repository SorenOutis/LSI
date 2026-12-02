export type AiActionStatus =
    | 'pending'
    | 'executing'
    | 'executed'
    | 'rejected'
    | 'failed'
    | 'expired';

export interface AiActionChange {
    field: string;
    before: unknown;
    after: unknown;
}

export interface StudyDeckDraftCard {
    id?: number | null;
    type: string;
    front: string;
    back?: string | null;
    answer_text?: string | null;
    explanation?: string | null;
    promptPreview?: string;
    revealPreview?: string;
    practiceEligible?: boolean;
}

export interface StudyDeckDraft {
    actionId: string;
    title: string;
    subject: string;
    description: string;
    deckStatus: string;
    cardCount: number;
    practiceCardCount: number;
    editorUrl: string | null;
    studentUrl: string | null;
    cards: StudyDeckDraftCard[];
}

export interface PendingAiAction {
    id: string;
    actionType: string;
    title: string;
    summary: string;
    status: AiActionStatus;
    workspace: { id: string; name: string } | null;
    changes: AiActionChange[];
    studyDeckDraft?: StudyDeckDraft | null;
    expiresAt: string | null;
    approvedAt: string | null;
    executedAt: string | null;
    result: string | null;
    error: string | null;
    nonce: string | null;
}
