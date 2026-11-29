<?php

namespace App\Ai\Tools;

use App\Ai\Support\ToolList;
use App\Models\Announcement;
use App\Support\WorkspaceContext;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Stringable;

class AnnouncementsAdminTool implements Tool
{
    public function name(): string
    {
        return 'announcements_admin';
    }

    public function description(): Stringable|string
    {
        return 'List announcements in the active workspace with ID, title, description preview, target section, and creation date. Supports text search, section, and limit filters; the response always states the true total and whether the list is complete.';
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
        $sectionId = (int) ($request['section_id'] ?? 0);
        $limit = min(max((int) ($request['limit'] ?? 20), 1), 50);

        $query = Announcement::query()
            ->withoutGlobalScope('workspace')
            ->where('workspace_id', $workspaceId)
            ->with('section:id,name')
            ->when($search !== '', fn ($builder) => $builder
                ->where(fn ($inner) => $inner
                    ->where('title', 'like', "%{$search}%")
                    ->orWhere('description', 'like', "%{$search}%")))
            ->when($sectionId > 0, fn ($builder) => $builder
                ->where(fn ($inner) => $inner
                    ->where('section_id', $sectionId)
                    ->orWhereNull('section_id')));

        $total = (clone $query)->count();

        $announcements = $query
            ->latest('id')
            ->limit($limit)
            ->get()
            ->map(fn (Announcement $announcement) => [
                'id' => $announcement->id,
                'title' => $announcement->title,
                'description' => $announcement->description,
                'section' => $announcement->section?->name ?? 'All sections',
                'created_at' => $announcement->created_at?->format('M d, Y'),
            ])
            ->values()
            ->all();

        return ToolList::json('announcements', $announcements, $total, [
            'filters' => array_filter([
                'search' => $search !== '' ? $search : null,
                'section_id' => $sectionId > 0 ? $sectionId : null,
            ], fn ($value): bool => $value !== null),
            'message' => $total === 0
                ? 'There are no announcements matching in this workspace yet. You can post one using post_announcement.'
                : null,
        ]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'search' => $schema->string()->description('Optional title or description search term.'),
            'section_id' => $schema->integer()->description('Optional section ID; includes announcements targeted at that section plus workspace-wide ones.'),
            'limit' => $schema->integer()->description('Maximum announcements to return (1-50, default 20). The response reports the full total.'),
        ];
    }
}
