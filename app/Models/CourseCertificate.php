<?php

namespace App\Models;

use App\Models\Concerns\BelongsToWorkspace;
use App\Models\Concerns\HasPublicUuid;
use App\Support\PaymentPricing;
use Database\Factories\CourseCertificateFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class CourseCertificate extends Model
{
    /** @use HasFactory<CourseCertificateFactory> */
    use BelongsToWorkspace, HasFactory, HasPublicUuid, SoftDeletes;

    protected $fillable = [
        'uuid',
        'workspace_id',
        'user_id',
        'course_id',
        'certificate_code',
        'verification_code',
        'issued_at',
        'paid_at',
        'payment_reference',
        'payment_amount_centavos',
        'meta',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'issued_at' => 'immutable_datetime',
            'paid_at' => 'immutable_datetime',
            'payment_amount_centavos' => 'integer',
            'meta' => 'array',
        ];
    }

    public function isReleasedFor(?User $user = null): bool
    {
        if ($this->paid_at !== null) {
            return true;
        }

        $actor = $user ?? $this->user;

        if ($actor?->is_admin) {
            return true;
        }

        $meta = is_array($this->meta) ? $this->meta : [];

        if (array_key_exists('require_payment', $meta)) {
            return $meta['require_payment'] === false;
        }

        if ($actor?->has_paid_course_access) {
            return true;
        }

        if (! PaymentPricing::sectionCertificatePaymentRequired()) {
            return true;
        }

        if (PaymentPricing::certificateReleasePricePhp($this->course) <= 0) {
            return true;
        }

        if ($actor !== null && ! $actor->isGuestLearner()) {
            return false;
        }

        return true;
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function course(): BelongsTo
    {
        return $this->belongsTo(Course::class)->withoutGlobalScope('workspace');
    }
}
