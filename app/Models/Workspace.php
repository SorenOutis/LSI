<?php

namespace App\Models;

use App\Support\PaymentPricing;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class Workspace extends Model
{
    use HasFactory;

    public const ROLE_OWNER = 'owner';

    public const ROLE_ADMIN = 'admin';

    public const ROLE_STUDENT = 'student';

    /**
     * Tenant-owned tables whose workspace_id FK uses ON DELETE SET NULL.
     * Deleting a workspace must remove these rows explicitly so they are
     * never orphaned to workspace_id = NULL (which BelongsToWorkspace treats
     * as globally visible to guests and tenantless users).
     *
     * Audit/history tables (payment_transactions, educator_access_requests)
     * are intentionally excluded and preserved with workspace_id = NULL.
     *
     * @var list<string>
     */
    public const NULL_ON_DELETE_TENANT_TABLES = [
        'activity_tasks',
        'assignment_group_invites',
        'assignment_groups',
        'community_stories',
        'echo_unmatched_prompts',
        'learning_materials',
        'learning_material_categories',
        'profile_music_tracks',
        'study_deck_categories',
        'support_tickets',
    ];

    protected $fillable = [
        'name',
        'slug',
        'created_by',
        'paid_seats',
        'billing_cycle',
        'plan_paid_at',
        'plan_expires_at',
        'trial_ends_at',
        'is_complimentary',
        'locked_at',
        'preferred_billing_cycle',
        'trial_reminder_sent_at',
        'trial_expired_notified_at',
        'last_payment_reference',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'archived_at' => 'immutable_datetime',
            'paid_seats' => 'integer',
            'plan_paid_at' => 'immutable_datetime',
            'plan_expires_at' => 'immutable_datetime',
            'trial_ends_at' => 'immutable_datetime',
            'is_complimentary' => 'boolean',
            'locked_at' => 'immutable_datetime',
            'trial_reminder_sent_at' => 'immutable_datetime',
            'trial_expired_notified_at' => 'immutable_datetime',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (Workspace $workspace): void {
            $workspace->public_id ??= (string) Str::uuid7();

            if (! $workspace->slug) {
                $base = Str::slug($workspace->name) ?: 'workspace';
                $slug = $base;
                $suffix = 2;

                while (static::query()->where('slug', $slug)->exists()) {
                    $slug = "{$base}-{$suffix}";
                    $suffix++;
                }

                $workspace->slug = $slug;
            }
        });

        static::deleting(function (Workspace $workspace): void {
            User::query()
                ->where('current_workspace_id', $workspace->id)
                ->update(['current_workspace_id' => null]);

            foreach (self::NULL_ON_DELETE_TENANT_TABLES as $table) {
                DB::table($table)->where('workspace_id', $workspace->id)->delete();
            }

            $workspace->users()->detach();
        });
    }

    public static function createForOwner(User $owner, ?string $name = null): self
    {
        return DB::transaction(function () use ($owner, $name): self {
            $workspace = static::query()->create([
                'name' => $name ?: "{$owner->name}'s Workspace",
                'created_by' => $owner->id,
            ]);

            $workspace->users()->attach($owner->id, ['role' => self::ROLE_OWNER]);
            $owner->forceFill(['current_workspace_id' => $workspace->id])->save();

            return $workspace;
        });
    }

    public function archive(User $actor): void
    {
        if ((int) $actor->current_workspace_id === (int) $this->id) {
            $hasReplacement = $actor->workspaces()
                ->whereNull('workspaces.archived_at')
                ->whereKeyNot($this->id)
                ->exists();

            abort_unless(
                $hasReplacement,
                422,
                'Assign another active workspace before archiving your current one.',
            );
        }

        DB::transaction(function () use ($actor): void {
            $this->forceFill([
                'archived_at' => now(),
                'archived_by' => $actor->id,
            ])->save();

            foreach ($this->users()->get(['users.id', 'current_workspace_id']) as $user) {
                if ((int) $user->current_workspace_id !== (int) $this->id) {
                    continue;
                }

                $replacement = $user->workspaces()
                    ->whereNull('workspaces.archived_at')
                    ->whereKeyNot($this->id)
                    ->orderBy('workspaces.id')
                    ->value('workspaces.id');
                $user->forceFill(['current_workspace_id' => $replacement])->save();
            }
        });
    }

    public function restore(): void
    {
        $this->forceFill([
            'archived_at' => null,
            'archived_by' => null,
        ])->save();
    }

    public function isArchived(): bool
    {
        return $this->archived_at !== null;
    }

    public function isOnActiveTrial(): bool
    {
        return $this->trial_ends_at !== null && $this->trial_ends_at->isFuture();
    }

    public function hasActivePaidPlan(): bool
    {
        return $this->plan_expires_at !== null && $this->plan_expires_at->isFuture();
    }

    public function isManuallyLocked(): bool
    {
        return $this->locked_at !== null;
    }

    public function hasActiveAccess(): bool
    {
        if ($this->isManuallyLocked()) {
            return false;
        }

        if ($this->is_complimentary || $this->hasActivePaidPlan() || $this->isOnActiveTrial()) {
            return true;
        }

        if ($this->trial_ends_at === null && $this->plan_expires_at === null) {
            return true;
        }

        return false;
    }

    public function billableSeatCount(): int
    {
        return max(1, (int) $this->admins()->count());
    }

    public function maxStudentLimit(): ?int
    {
        if ($this->is_complimentary) {
            return null;
        }

        if ($this->hasActivePaidPlan()) {
            $seats = max(1, (int) ($this->paid_seats ?: $this->billableSeatCount()));

            return $seats * PaymentPricing::workspaceStudentsPerSeat();
        }

        if ($this->isOnActiveTrial()) {
            return PaymentPricing::workspaceTrialMaxStudents();
        }

        return null;
    }

    public function canAcceptStudent(?User $student = null): bool
    {
        if ($student !== null && $this->users()->whereKey($student->id)->exists()) {
            return true;
        }

        $limit = $this->maxStudentLimit();
        if ($limit === null) {
            return true;
        }

        return $this->students()->count() < $limit;
    }

    public function studentLimitExceededMessage(): string
    {
        $limit = $this->maxStudentLimit() ?? PaymentPricing::workspaceStudentsPerSeat();

        if ($this->hasActivePaidPlan()) {
            $seats = max(1, (int) ($this->paid_seats ?: $this->billableSeatCount()));
            $perSeat = PaymentPricing::workspaceStudentsPerSeat();
            $seatWord = $seats === 1 ? 'seat' : 'seats';

            return "This school workspace has reached its {$limit}-student capacity ({$seats} paid {$seatWord} × {$perSeat} students/seat). Ask your school admin to add another seat.";
        }

        return "This workspace's free trial has reached its {$limit}-student limit. Ask your instructor to activate their workspace plan.";
    }

    public function hasActiveInProgressExam(): bool
    {
        return ExamLiveSession::query()
            ->whereHas('exam', fn ($query) => $query
                ->withoutGlobalScope('workspace')
                ->where('workspace_id', $this->id))
            ->whereNotNull('started_at')
            ->whereIn('status', ['starting', 'in_progress', 'submitting'])
            ->where('last_seen_at', '>=', now()->subHours(4))
            ->whereNotExists(function ($query): void {
                $query->select(DB::raw(1))
                    ->from('exam_submissions')
                    ->whereColumn('exam_submissions.user_id', 'exam_live_sessions.user_id')
                    ->whereColumn('exam_submissions.exam_id', 'exam_live_sessions.exam_id')
                    ->whereColumn('exam_submissions.exam_part_id', 'exam_live_sessions.exam_part_id');
            })
            ->exists();
    }

    public function trialDaysRemaining(): int
    {
        if (! $this->isOnActiveTrial()) {
            return 0;
        }

        return max(1, (int) ceil(now()->diffInHours($this->trial_ends_at) / 24));
    }

    public function accessStatusLabel(): string
    {
        if ($this->isManuallyLocked()) {
            return 'Locked';
        }

        if ($this->is_complimentary) {
            return 'Complimentary';
        }

        if ($this->hasActivePaidPlan()) {
            return 'Paid Plan';
        }

        if ($this->isOnActiveTrial()) {
            return 'Trial ('.$this->trialDaysRemaining().'d left)';
        }

        if ($this->trial_ends_at !== null) {
            return 'Trial Expired';
        }

        if ($this->plan_expires_at !== null) {
            return 'Plan Expired';
        }

        return 'Active';
    }

    public function accessStatusColor(): string
    {
        return match (true) {
            $this->isManuallyLocked() => 'danger',
            $this->is_complimentary => 'info',
            $this->hasActivePaidPlan() => 'success',
            $this->isOnActiveTrial() => $this->trialDaysRemaining() <= 3 ? 'warning' : 'success',
            $this->trial_ends_at !== null || $this->plan_expires_at !== null => 'danger',
            default => 'gray',
        };
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function archiver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'archived_by');
    }

    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'workspace_user')
            ->withPivot('role')
            ->withTimestamps();
    }

    public function admins(): BelongsToMany
    {
        return $this->users()->wherePivotIn('role', [self::ROLE_OWNER, self::ROLE_ADMIN]);
    }

    public function students(): BelongsToMany
    {
        return $this->users()->wherePivot('role', self::ROLE_STUDENT);
    }

    public function sections(): HasMany
    {
        return $this->hasMany(Section::class);
    }

    public function courses(): HasMany
    {
        return $this->hasMany(Course::class);
    }

    public function assignments(): HasMany
    {
        return $this->hasMany(Assignment::class);
    }

    public function exams(): HasMany
    {
        return $this->hasMany(Exam::class);
    }

    public function pendingAiActions(): HasMany
    {
        return $this->hasMany(PendingAiAction::class);
    }

    public function aiBudgetPeriods(): HasMany
    {
        return $this->hasMany(AiBudgetPeriod::class);
    }

    public function aiBudgetReservations(): HasMany
    {
        return $this->hasMany(AiBudgetReservation::class);
    }

    public function aiBudgetEvents(): HasMany
    {
        return $this->hasMany(AiBudgetEvent::class);
    }

    public function aiEssayFeedbackDrafts(): HasMany
    {
        return $this->hasMany(AiEssayFeedbackDraft::class);
    }

    public function aiReviewEvents(): HasMany
    {
        return $this->hasMany(AiReviewEvent::class);
    }
}
