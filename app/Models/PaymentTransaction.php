<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PaymentTransaction extends Model
{
    use HasFactory;

    public const TYPE_COURSE_ACCESS = 'course_access';

    public const TYPE_CERTIFICATE_RELEASE = 'certificate_release';

    public const TYPE_WORKSPACE_SEATS = 'workspace_seats';

    protected $fillable = [
        'user_id',
        'workspace_id',
        'course_id',
        'course_certificate_id',
        'type',
        'status',
        'amount_centavos',
        'currency',
        'provider',
        'reference',
        'description',
        'meta',
        'paid_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'amount_centavos' => 'integer',
            'meta' => 'array',
            'paid_at' => 'immutable_datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function workspace(): BelongsTo
    {
        return $this->belongsTo(Workspace::class);
    }

    public function course(): BelongsTo
    {
        return $this->belongsTo(Course::class);
    }

    public function courseCertificate(): BelongsTo
    {
        return $this->belongsTo(CourseCertificate::class);
    }

    public function invoiceNumber(): string
    {
        $year = ($this->paid_at ?? now())->format('Y');

        return sprintf('INV-%s-%06d', $year, (int) $this->id);
    }

    public function amountLabel(): string
    {
        return '₱'.number_format((int) round($this->amount_centavos / 100));
    }

    public static function typeLabel(string $type): string
    {
        return match ($type) {
            self::TYPE_COURSE_ACCESS => 'LSI Pro',
            self::TYPE_CERTIFICATE_RELEASE => 'Certificate',
            self::TYPE_WORKSPACE_SEATS => 'Workspace Seats',
            default => ucfirst(str_replace('_', ' ', $type)),
        };
    }
}
