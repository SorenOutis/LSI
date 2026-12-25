<?php

namespace App\Http\Controllers;

use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class CourseAccessCheckoutController extends Controller
{
    /**
     * Unlock full course access (Modules 2+) via the built-in demo checkout.
     */
    public function __invoke(Request $request): JsonResponse|RedirectResponse
    {
        $request->validate([
            'payment_method' => ['required', 'string', 'in:gcash,maya,card'],
            'billing_name' => ['required', 'string', 'max:120'],
        ]);

        $user = $request->user();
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
}
