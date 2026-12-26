<?php

namespace App\Services;

use App\Models\PaymentTransaction;
use App\Models\User;
use App\Models\Voucher;
use App\Models\VoucherRedemption;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class VoucherService
{
    /**
     * Validate a voucher code for the given learner and checkout purpose,
     * returning the computed discount breakdown in centavos.
     *
     * @return array{
     *     voucher: Voucher,
     *     original_amount_centavos: int,
     *     discount_amount_centavos: int,
     *     final_amount_centavos: int,
     *     is_free: bool
     * }
     */
    public function validateForUser(
        string $rawCode,
        User $user,
        string $purpose,
        int $originalAmountCentavos,
    ): array {
        $code = Voucher::normalizeCode($rawCode);

        if ($code === '') {
            throw ValidationException::withMessages([
                'voucher_code' => 'Please enter a voucher code.',
            ]);
        }

        $voucher = Voucher::query()->where('code', $code)->first();

        if ($voucher === null) {
            throw ValidationException::withMessages([
                'voucher_code' => 'Invalid voucher code.',
            ]);
        }

        if ($voucher->isClosed()) {
            throw ValidationException::withMessages([
                'voucher_code' => 'This voucher code has been closed.',
            ]);
        }

        if ($voucher->isExpired()) {
            throw ValidationException::withMessages([
                'voucher_code' => 'This voucher code has expired.',
            ]);
        }

        if ($voucher->isMaxedOut()) {
            throw ValidationException::withMessages([
                'voucher_code' => 'This voucher code has reached its redemption limit.',
            ]);
        }

        if ($voucher->applies_to !== Voucher::APPLIES_ALL && $voucher->applies_to !== $purpose) {
            throw ValidationException::withMessages([
                'voucher_code' => 'This voucher code does not apply to this checkout.',
            ]);
        }

        $alreadyRedeemed = VoucherRedemption::query()
            ->where('voucher_id', $voucher->id)
            ->where('user_id', $user->id)
            ->exists();

        if ($alreadyRedeemed) {
            throw ValidationException::withMessages([
                'voucher_code' => 'You have already redeemed this voucher code.',
            ]);
        }

        $discountCentavos = $this->calculateDiscountCentavos($voucher, $originalAmountCentavos);
        $finalCentavos = max(0, $originalAmountCentavos - $discountCentavos);

        return [
            'voucher' => $voucher,
            'original_amount_centavos' => $originalAmountCentavos,
            'discount_amount_centavos' => $discountCentavos,
            'final_amount_centavos' => $finalCentavos,
            'is_free' => $finalCentavos === 0,
        ];
    }

    /**
     * Atomically and idempotently record a student's voucher redemption.
     */
    public function recordRedemption(
        Voucher $voucher,
        User $user,
        string $purpose,
        int $originalAmountCentavos,
        int $finalAmountCentavos,
        ?PaymentTransaction $transaction = null,
    ): VoucherRedemption {
        return DB::transaction(function () use (
            $voucher,
            $user,
            $purpose,
            $originalAmountCentavos,
            $finalAmountCentavos,
            $transaction,
        ): VoucherRedemption {
            $locked = Voucher::query()->lockForUpdate()->findOrFail($voucher->id);

            $existing = VoucherRedemption::query()
                ->where('voucher_id', $locked->id)
                ->where('user_id', $user->id)
                ->first();

            if ($existing !== null) {
                if ($transaction !== null && $existing->payment_transaction_id === null) {
                    $existing->forceFill(['payment_transaction_id' => $transaction->id])->save();
                }

                return $existing;
            }

            if ($locked->max_uses !== null && $locked->uses_count >= $locked->max_uses) {
                throw ValidationException::withMessages([
                    'voucher_code' => 'This voucher code has reached its redemption limit.',
                ]);
            }

            $discountAmountCentavos = max(0, $originalAmountCentavos - $finalAmountCentavos);

            $redemption = VoucherRedemption::query()->create([
                'voucher_id' => $locked->id,
                'user_id' => $user->id,
                'payment_transaction_id' => $transaction?->id,
                'purpose' => $purpose,
                'original_amount_centavos' => max(0, $originalAmountCentavos),
                'discount_amount_centavos' => $discountAmountCentavos,
                'final_amount_centavos' => max(0, $finalAmountCentavos),
                'redeemed_at' => now(),
            ]);

            $locked->increment('uses_count');

            return $redemption;
        });
    }

    private function calculateDiscountCentavos(Voucher $voucher, int $originalAmountCentavos): int
    {
        return match ($voucher->discount_type) {
            Voucher::DISCOUNT_PERCENT => (int) round(
                $originalAmountCentavos * min(100, max(0, (int) $voucher->discount_value)) / 100
            ),
            Voucher::DISCOUNT_FIXED => min(
                $originalAmountCentavos,
                max(0, ((int) $voucher->discount_value) * 100)
            ),
            default => $originalAmountCentavos,
        };
    }
}
