<?php

namespace App\Ai\Tools;

use App\Enums\StudyDeckStatus;
use App\Models\StudyDeck;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Stringable;

class DeleteStudyDeckTool extends PendingWriteTool implements Tool
{
    public function name(): string
    {
        return 'delete_study_deck';
    }

    public function description(): Stringable|string
    {
        return 'Prepare the permanent deletion of a workspace Study Hub flashcard deck (and its cards and student study sessions) for human approval. Never deletes directly; stages a high-impact approval card.';
    }

    public function handle(Request $request): Stringable|string
    {
        if ($error = $this->adminError()) {
            return $error;
        }

        $workspaceId = $this->workspaceId();
        if (! $workspaceId) {
            return 'Error: no active workspace selected.';
        }

        $deck = StudyDeck::query()
            ->withoutGlobalScope('workspace')
            ->where('workspace_id', $workspaceId)
            ->withCount(['cards', 'sessions'])
            ->find((int) ($request['deck_id'] ?? 0));

        if (! $deck) {
            return 'Error: study deck not found in this workspace. Use study_decks_admin for valid deck IDs.';
        }

        $status = $deck->status instanceof StudyDeckStatus ? $deck->status->value : (string) $deck->status;

        return $this->stageAction(
            type: 'delete_study_deck',
            title: "Delete study deck: {$deck->title}",
            summary: sprintf(
                'Permanently delete study deck "%s" (ID %d, %d cards, %d sessions).',
                $deck->title,
                $deck->id,
                (int) $deck->cards_count,
                (int) $deck->sessions_count,
            ),
            payload: [
                'deck_id' => $deck->id,
                'expected_updated_at' => $deck->updated_at?->toJSON(),
            ],
            changes: [
                ['field' => 'Record', 'before' => "Study Deck #{$deck->id} ({$status})", 'after' => 'Permanently deleted'],
                ['field' => 'Title', 'before' => $deck->title, 'after' => 'Removed'],
                ['field' => 'Cards', 'before' => "{$deck->cards_count} flashcard(s)", 'after' => 'Deleted'],
                ['field' => 'Sessions', 'before' => "{$deck->sessions_count} study session(s)", 'after' => 'Deleted'],
            ],
        );
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'deck_id' => $schema->integer()->description('ID of the workspace study deck to delete.')->required(),
        ];
    }
}
