<?php

namespace App\Http\Controllers;

use App\Models\CourseCertificate;
use App\Models\Voucher;
use App\Services\VoucherService;
use App\Support\PaymentPricing;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class VoucherPreviewController extends Controller
{
    public function __invoke(Request $request, VoucherService $vouchers): JsonResponse
    {
        $validated = $request->validate([
            'voucher_code' => ['required', 'string', 'max:40'],
            'purpose' => ['required', 'string', 'in:'.Voucher::APPLIES_COURSE_ACCESS.','.Voucher::APPLIES_CERTIFICATE_RELEASE],
            'certificate_uuid' => ['nullable', 'string', 'max:64'],
        ]);

        $purpose = $validated['purpose'];
        $originalCentavos = PaymentPricing::courseAccessAmountCentavos();

        if ($purpose === Voucher::APPLIES_CERTIFICATE_RELEASE) {
            $certificate = null;
            $certUuid = (string) ($validated['certificate_uuid'] ?? '');

            if ($certUuid !== '' && Str::isUuid($certUuid)) {
                $certificate = CourseCertificate::withoutGlobalScope('workspace')
                    ->with('course')
                    ->where('uuid', $certUuid)
                    ->first();
            }

            $originalCentavos = PaymentPricing::certificateReleaseAmountCentavos($certificate?->course);
        }

        $result = $vouchers->validateForUser(
            $validated['voucher_code'],
            $request->user(),
            $purpose,
            $originalCentavos,
        );

        /** @var Voucher $voucher */
        $voucher = $result['voucher'];
        $originalPhp = (int) round($result['original_amount_centavos'] / 100);
        $discountPhp = (int) round($result['discount_amount_centavos'] / 100);
        $finalPhp = (int) round($result['final_amount_centavos'] / 100);

        return response()->json([
            'code' => $voucher->code,
            'name' => $voucher->name,
            'discountLabel' => $voucher->discountLabel(),
            'originalPriceLabel' => '₱'.number_format($originalPhp),
            'finalPriceLabel' => '₱'.number_format($finalPhp),
            'discountAmountPhp' => $discountPhp,
            'finalAmountPhp' => $finalPhp,
            'finalAmountCentavos' => $result['final_amount_centavos'],
            'isFree' => $result['is_free'],
        ]);
    }
}
