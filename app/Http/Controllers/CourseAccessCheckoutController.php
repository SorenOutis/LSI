<?php

namespace App\Http\Controllers;

use App\Models\Course;
use App\Services\StripeCourseCheckoutService;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

class CourseAccessCheckoutController extends Controller
{
    /**
     * Unlock full course access (Modules 2+) via Stripe Checkout when configured,
     * falling back to the built-in demo checkout otherwise.
     */
    public function __invoke(Request $request, StripeCourseCheckoutService $stripe): JsonResponse|RedirectResponse|Response
    {
        $user = $request->user();

        if ($stripe->isConfigured()) {
            $validated = $request->validate([
                'course_uuid' => ['nullable', 'string', 'max:64'],
            ]);

            $courseUuid = $validated['course_uuid'] ?? null;
            $routeParams = array_filter(['course' => $courseUuid], fn ($value): bool => filled($value));
            $baseSuccessUrl = route('courses.access.checkout.success', $routeParams);
            $successUrl = $baseSuccessUrl.(str_contains($baseSuccessUrl, '?') ? '&' : '?').'session_id={CHECKOUT_SESSION_ID}';
            $cancelUrl = route('courses.access.checkout.cancel', $routeParams);

            $session = $stripe->createCheckoutSession($user, $successUrl, $cancelUrl, $courseUuid);

            if ($request->header('X-Inertia')) {
                return Inertia::location($session['url']);
            }

            if ($request->expectsJson()) {
                return response()->json([
                    'checkout_url' => $session['url'],
                    'session_id' => $session['id'],
                ]);
            }

            return redirect()->away($session['url']);
        }

        $request->validate([
            'payment_method' => ['required', 'string', 'in:gcash,maya,card'],
            'billing_name' => ['required', 'string', 'max:120'],
        ]);

        $now = CarbonImmutable::now();
        $reference = 'PAY-'.$now->format('Y').'-'.strtoupper(Str::random(8));

        $user->forceFill([
            'has_paid_course_access' => true,
            'course_access_paid_at' => $now,
            'course_access_payment_reference' => $reference,
        ])->save();

        $message = 'Full course access unlocked! All modules and certificates are now available.';

        if ($request->expectsJson()) {
            return response()->json([
                'unlocked' => true,
                'payment_reference' => $reference,
                'message' => $message,
            ]);
        }

        return back()->with('success', $message);
    }

    /**
     * Handle return from a completed Stripe Checkout session and verify payment server-side.
     */
    public function success(Request $request, StripeCourseCheckoutService $stripe): RedirectResponse
    {
        $sessionId = (string) $request->query('session_id', '');
        $course = $this->resolveCourse($request->query('course'));
        $target = $course !== null ? route('courses.show', $course) : route('study.index');

        if (! $stripe->isConfigured() || $sessionId === '') {
            return redirect($target)->with('error', 'Could not verify Stripe checkout session.');
        }

        try {
            $session = $stripe->retrieveCheckoutSession($sessionId);
        } catch (Throwable) {
            return redirect($target)->with('error', 'Could not verify Stripe checkout session.');
        }

        $expectedUserId = (string) ($session->client_reference_id ?? $session->metadata->user_id ?? '');
        $isPaid = ($session->payment_status ?? null) === 'paid';
        $matchesUser = $expectedUserId !== '' && $expectedUserId === (string) $request->user()->id;

        if (! $isPaid || ! $matchesUser) {
            return redirect($target)->with('error', 'Payment has not been completed yet. Please try again.');
        }

        $reference = (string) (($session->payment_intent ?? null) ?: ($session->id ?? $sessionId));
        $stripe->grantCourseAccess($request->user(), $reference);

        return redirect($target)->with('success', 'Full course access unlocked! All modules and certificates are now available.');
    }

    /**
     * Handle a canceled Stripe Checkout redirect back to the course paywall.
     */
    public function cancel(Request $request): RedirectResponse
    {
        $course = $this->resolveCourse($request->query('course'));

        if ($course !== null) {
            return redirect(route('courses.show', ['course' => $course, 'unlock' => 1]))
                ->with('status', 'Checkout was canceled. No payment was charged.');
        }

        return redirect()->route('study.index')
            ->with('status', 'Checkout was canceled. No payment was charged.');
    }

    /**
     * Resolve an optional course UUID query parameter into a Course model.
     */
    private function resolveCourse(mixed $courseUuid): ?Course
    {
        if (! is_string($courseUuid) || $courseUuid === '') {
            return null;
        }

        return Course::query()->where('uuid', $courseUuid)->first();
    }
}
