<?php

namespace App\Http\Middleware;

use App\Models\Workspace;
use App\Support\WorkspaceContext;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureWorkspaceAccessActive
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user || $user->isSuperAdmin() || ! $user->is_admin) {
            return $next($request);
        }

        if ($request->is('admin/queue-monitors*')) {
            abort(403);
        }

        if (
            $request->routeIs('filament.admin.auth.logout')
            || $request->routeIs('filament.admin.pages.workspace-locked')
            || $request->is('admin/workspace-locked')
            || $request->is('admin/workspace-seats*')
            || $request->is('admin/logout')
        ) {
            return $next($request);
        }

        $context = app(WorkspaceContext::class);
        $workspace = $context->workspace();

        if (! $workspace instanceof Workspace && $user->current_workspace_id) {
            $workspace = Workspace::query()->find($user->current_workspace_id);
        }

        if ($workspace instanceof Workspace && ! $workspace->hasActiveAccess() && ! $workspace->hasActiveInProgressExam()) {
            return redirect('/admin/workspace-locked');
        }

        return $next($request);
    }
}
