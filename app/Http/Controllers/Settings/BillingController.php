<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Models\PaymentTransaction;
use App\Support\PaymentPricing;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class BillingController extends Controller
{
    public function index(Request $request): Response
    {
        $user = $request->user();

        $transactions = PaymentTransaction::query()
            ->with('course:id,name')
            ->where('user_id', $user->id)
            ->latest('paid_at')
            ->get()
            ->map(function (PaymentTransaction $transaction) use ($user): array {
                $amountPhp = (int) round(((int) $transaction->amount_centavos) / 100);

                return [
                    'id' => $transaction->id,
                    'invoiceNumber' => $transaction->invoiceNumber(),
                    'type' => $transaction->type,
                    'typeLabel' => PaymentTransaction::typeLabel($transaction->type),
                    'description' => $transaction->description ?: PaymentTransaction::typeLabel($transaction->type),
                    'amountLabel' => '₱'.number_format($amountPhp),
                    'provider' => $transaction->provider,
                    'reference' => $transaction->reference,
                    'status' => $transaction->status,
                    'paidAt' => $transaction->paid_at?->toIso8601String(),
                    'paidAtLabel' => $transaction->paid_at?->timezone('Asia/Manila')->format('M j, Y · g:i A') ?? '—',
                    'receiptEmail' => $user->email,
                    'courseName' => $transaction->course?->name,
                ];
            })
            ->values()
            ->all();

        return Inertia::render('settings/Billing', [
            'transactions' => $transactions,
            'accountPlan' => [
                'hasCourseAccess' => (bool) $user->has_paid_course_access,
                'courseAccessPriceLabel' => PaymentPricing::courseAccessPriceLabel(),
                'paidAtLabel' => $user->course_access_paid_at?->timezone('Asia/Manila')->format('M j, Y') ?? null,
            ],
        ]);
    }
}
