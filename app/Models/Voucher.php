<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Voucher extends Model
{
    use HasFactory;

    public const DISCOUNT_FREE = 'free';

    public const DISCOUNT_PERCENT = 'percent';

    public const DISCOUNT_FIXED = 'fixed';

    public const APPLIES_ALL = 'all';

    public const APPLIES_COURSE_ACCESS = 'course_access';

    public const APPLIES_CERTIFICATE_RELEASE = 'certificate_release';

    protected $fillable = [
        'code',
        'name',
        'discount_type',
        'discount_value',
        'applies_to',
        'max_uses',
        'uses_count',
        'expires_at',
        'is_active',
        'closed_at',
        'created_by',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'discount_value' => 'integer',
            'max_uses' => 'integer',
            'uses_count' => 'integer',
            'expires_at' => 'immutable_datetime',
            'is_active' => 'boolean',
            'closed_at' => 'immutable_datetime',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (Voucher $voucher): void {
            $voucher->code = self::normalizeCode((string) $voucher->code);

            if ($voucher->discount_type === self::DISCOUNT_FREE) {
                $voucher->discount_value = 0;
            }
        });
    }

    public static function normalizeCode(string $code): string
    {
        return strtoupper(trim($code));
    }

    public static function generateRandomCode(string $prefix = 'LSI'): string
    {
        $alphabet = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
        $normalizedPrefix = self::normalizeCode($prefix);

        do {
            $partA = '';
            $partB = '';
            for ($i = 0; $i < 4; $i++) {
                $partA .= $alphabet[random_int(0, strlen($alphabet) - 1)];
                $partB .= $alphabet[random_int(0, strlen($alphabet) - 1)];
            }
            $code = $normalizedPrefix !== '' ? "{$normalizedPrefix}-{$partA}-{$partB}" : "{$partA}-{$partB}";
        } while (static::query()->where('code', $code)->exists());

        return $code;
    }

    public function isClosed(): bool
    {
        return ! $this->is_active || $this->closed_at !== null;
    }

    public function isExpired(): bool
    {
        return $this->expires_at !== null && $this->expires_at->isPast();
    }

    public function isMaxedOut(): bool
    {
        return $this->max_uses !== null && $this->uses_count >= $this->max_uses;
    }

    public function isRedeemable(): bool
    {
        return ! $this->isClosed() && ! $this->isExpired() && ! $this->isMaxedOut();
    }

    public function statusLabel(): string
    {
        if ($this->isClosed()) {
            return 'Closed';
        }

        if ($this->isExpired()) {
            return 'Expired';
        }

        if ($this->isMaxedOut()) {
            return 'Maxed Out';
        }

        return 'Active';
    }

    public function statusColor(): string
    {
        return match ($this->statusLabel()) {
            'Closed' => 'danger',
            'Expired' => 'warning',
            'Maxed Out' => 'gray',
            default => 'success',
        };
    }

    public function discountLabel(): string
    {
        return match ($this->discount_type) {
            self::DISCOUNT_PERCENT => min(100, max(0, (int) $this->discount_value)).'% Off',
            self::DISCOUNT_FIXED => '₱'.number_format(max(0, (int) $this->discount_value)).' Off',
            default => '100% Free',
        };
    }

    public function appliesToLabel(): string
    {
        return match ($this->applies_to) {
            self::APPLIES_COURSE_ACCESS => 'LSI Pro Lifetime',
            self::APPLIES_CERTIFICATE_RELEASE => 'Certificate Release',
            default => 'All Student Checkouts',
        };
    }

    public function redemptions(): HasMany
    {
        return $this->hasMany(VoucherRedemption::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
