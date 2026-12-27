<?php

namespace App\Http\Middleware;

use App\Support\StudentPageRegistry;
use Closure;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

class EnsureStudentPageIsAvailable
{
    /**
     * Class-dependent student pages that require at least one enrolled section.
     * Self-study students without a section only access Dashboard and Study.
     *
     * @var list<string>
     */
    private const SECTION_REQUIRED_PAGES = [
        'exams',
        'assignments',
        'calendar',
        'library',
        'grades',
        'chats',
        'games',
    ];

    public function handle(Request $request, Closure $next, string $pageKey): Response
    {
        $user = $request->user();

        if ($user && $user->is_admin && ! $user->isSuperAdmin() && ! $request->is('api/chats*')) {
            if (! $request->isMethod('get') || $request->expectsJson()) {
                abort(403, 'Admin accounts must use the Admin Portal.');
            }

            return redirect('/admin');
        }

        $isAdmin = (bool) ($user?->is_admin || $user?->isSuperAdmin());

        if (
            $user &&
            ! $isAdmin &&
            in_array($pageKey, self::SECTION_REQUIRED_PAGES, true) &&
            ! $user->sections()->exists()
        ) {
            if (! $request->isMethod('get') || $request->expectsJson()) {
                abort(403, 'Join a class section to access this page.');
            }

            return redirect()
                ->route('dashboard')
                ->with('info', 'Join a class section to unlock class pages.');
        }

        $control = StudentPageRegistry::controlFor($pageKey);

        if ($isAdmin || $control['mode'] !== StudentPageRegistry::MODE_DISABLED) {
            return $next($request);
        }

        if (! $request->isMethod('get')) {
            abort(403, $control['message'] ?: 'This student page is currently unavailable.');
        }

        return Inertia::render('StudentPageUnavailable', [
            'pageTitle' => StudentPageRegistry::pages()[$pageKey]['label'] ?? 'Student Page',
            'message' => $control['message'] ?: 'This page is temporarily unavailable. Please check back later.',
        ])->toResponse($request)->setStatusCode(423);
    }
}
