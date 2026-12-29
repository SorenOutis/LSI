<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;

class EducatorAccessRequest extends Model
{
    use HasFactory;

    public const STATUS_PENDING = 'pending';

    public const STATUS_INVITED = 'invited';

    public const STATUS_COMPLETED = 'completed';

    public const STATUS_REJECTED = 'rejected';

    public const SETTING_APPROVAL_REQUIRED = 'educator_approval_required';

    public const INVITE_TTL_HOURS = 72;

    protected $fillable = [
        'name',
        'email',
        'workspace_name',
        'school_level',
        'notes',
        'status',
        'invite_token',
        'invite_expires_at',
        'invited_at',
        'invited_by',
        'completed_at',
        'user_id',
        'workspace_id',
        'rejection_reason',
        'rejected_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'invite_expires_at' => 'immutable_datetime',
            'invited_at' => 'immutable_datetime',
            'completed_at' => 'immutable_datetime',
            'rejected_at' => 'immutable_datetime',
        ];
    }

    public function inviter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'invited_by');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function workspace(): BelongsTo
    {
        return $this->belongsTo(Workspace::class);
    }

    public static function isApprovalRequired(): bool
    {
        $stored = Setting::getGlobal(self::SETTING_APPROVAL_REQUIRED, '1');

        return ! in_array($stored, ['0', 0, false, 'false'], true);
    }

    public static function pendingCount(): int
    {
        return self::query()->where('status', self::STATUS_PENDING)->count();
    }

    public function issueInvite(User $superAdmin, int $ttlHours = self::INVITE_TTL_HOURS): string
    {
        $now = CarbonImmutable::now();

        $this->forceFill([
            'status' => self::STATUS_INVITED,
            'invite_token' => Str::random(48),
            'invited_at' => $now,
            'invite_expires_at' => $now->addHours(max(1, $ttlHours)),
            'invited_by' => $superAdmin->id,
            'rejected_at' => null,
            'rejection_reason' => null,
        ])->save();

        return (string) $this->inviteUrl();
    }

    public function inviteUrl(): ?string
    {
        if (! $this->isInviteValid()) {
            return null;
        }

        return URL::temporarySignedRoute(
            'educator.onboarding',
            $this->invite_expires_at,
            ['token' => $this->invite_token],
        );
    }

    public function isInviteValid(): bool
    {
        return $this->status === self::STATUS_INVITED
            && filled($this->invite_token)
            && $this->invite_expires_at !== null
            && $this->invite_expires_at->isFuture();
    }
}
