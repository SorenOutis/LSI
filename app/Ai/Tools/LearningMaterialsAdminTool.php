<?php

namespace App\Ai\Tools;

use App\Ai\Support\ToolList;
use App\Models\LearningMaterial;
use App\Support\WorkspaceContext;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Stringable;

class LearningMaterialsAdminTool implements Tool
{
    public function name(): string
    {
        return 'materials_admin';
    }

    public function description(): Stringable|string
    {
        return 'List learning materials in the active workspace with ID, title, description, category, and publication status. Supports text search, status, and limit filters; the response always states the true total and whether the list is complete.';
    }

    public function handle(Request $request): Stringable|string
    {
        $admin = auth()->user();
        if (! $admin?->is_admin) {
            return 'Only admins can use this tool.';
        }

        $workspaceId = app(WorkspaceContext::class)->id();
        if (! $workspaceId) {
            return 'Error: no active workspace selected.';
        }

        $search = trim((string) ($request['search'] ?? ''));
        $status = trim((string) ($request['status'] ?? ''));
        $limit = min(max((int) ($request['limit'] ?? 20), 1), 50);

        $allowedStatuses = [LearningMaterial::STATUS_DRAFT, LearningMaterial::STATUS_PUBLISHED];

        if ($status !== '' && ! in_array($status, $allowedStatuses, true)) {
            return 'Error: status must be one of: '.implode(', ', $allowedStatuses).'.';
        }

        $query = LearningMaterial::query()
            ->withoutGlobalScope('workspace')
            ->where('workspace_id', $workspaceId)
            ->with('category:id,name')
            ->when($search !== '', fn ($builder) => $builder
                ->where(fn ($inner) => $inner
                    ->where('title', 'like', "%{$search}%")
                    ->orWhere('description', 'like', "%{$search}%")))
            ->when($status !== '', fn ($builder) => $builder->where('status', $status));

        $total = (clone $query)->count();

        $materials = $query
            ->orderBy('title')
            ->limit($limit)
            ->get()
            ->map(fn (LearningMaterial $material) => [
                'id' => $material->id,
                'title' => $material->title,
                'description' => $material->description,
                'category' => $material->category?->name,
                'status' => $material->status,
                'view_count' => $material->view_count,
            ])
            ->values()
            ->all();

        return ToolList::json('materials', $materials, $total, [
            'filters' => array_filter([
                'search' => $search !== '' ? $search : null,
                'status' => $status !== '' ? $status : null,
            ], fn ($value): bool => $value !== null),
            'message' => $total === 0
                ? 'There are no learning materials matching in this workspace yet. You can create one using create_learning_material.'
                : null,
        ]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'search' => $schema->string()->description('Optional title or description search term.'),
            'status' => $schema->string()->description('Optional status filter: draft or published.'),
            'limit' => $schema->integer()->description('Maximum materials to return (1-50, default 20). The response reports the full total.'),
        ];
    }
}
