<?php

namespace Database\Factories;

use App\Models\Voucher;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Voucher>
 */
class VoucherFactory extends Factory
{
    protected $model = Voucher::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'code' => Voucher::generateRandomCode('TEST'),
            'name' => fake()->words(3, true),
            'discount_type' => Voucher::DISCOUNT_FREE,
            'discount_value' => 0,
            'applies_to' => Voucher::APPLIES_ALL,
            'max_uses' => null,
            'uses_count' => 0,
            'expires_at' => null,
            'is_active' => true,
            'closed_at' => null,
        ];
    }

    public function percent(int $percent): static
    {
        return $this->state(fn (): array => [
            'discount_type' => Voucher::DISCOUNT_PERCENT,
            'discount_value' => $percent,
        ]);
    }

    public function fixed(int $phpAmount): static
    {
        return $this->state(fn (): array => [
            'discount_type' => Voucher::DISCOUNT_FIXED,
            'discount_value' => $phpAmount,
        ]);
    }

    public function closed(): static
    {
        return $this->state(fn (): array => [
            'is_active' => false,
            'closed_at' => now(),
        ]);
    }

    public function expired(): static
    {
        return $this->state(fn (): array => [
            'expires_at' => now()->subDay(),
        ]);
    }
}
