<?php

namespace App\Filament\Pages;

use App\Mail\EducatorAccessInviteMail;
use App\Models\EducatorAccessRequest;
use App\Models\Section;
use App\Models\Setting;
use App\Models\User;
use BackedEnum;
use Carbon\CarbonImmutable;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Support\Facades\Mail;
use UnitEnum;

class EducatorRequests extends Page implements HasTable
{
    use InteractsWithTable;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedAcademicCap;

    protected static string|UnitEnum|null $navigationGroup = 'Administration';

    protected static ?int $navigationSort = 5;

    protected static ?string $navigationLabel = 'Educator Requests';

    protected static ?string $title = 'Educator Access Requests';

    protected string $view = 'filament.pages.educator-requests';

    public static function canAccess(): bool
    {
        return (bool) auth()->user()?->isSuperAdmin();
    }

    public static function getNavigationBadge(): ?string
    {
        $count = EducatorAccessRequest::pendingCount();

        return $count > 0 ? (string) $count : null;
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return 'warning';
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('toggleApprovalGate')
                ->label(fn (): string => EducatorAccessRequest::isApprovalRequired() ? 'Approval Gate: ON' : 'Approval Gate: OFF')
                ->icon(fn (): Heroicon => EducatorAccessRequest::isApprovalRequired() ? Heroicon::OutlinedShieldCheck : Heroicon::OutlinedLockOpen)
                ->color(fn (): string => EducatorAccessRequest::isApprovalRequired() ? 'success' : 'gray')
                ->requiresConfirmation()
                ->modalHeading(fn (): string => EducatorAccessRequest::isApprovalRequired()
                    ? 'Disable super-admin approval?'
                    : 'Enable super-admin approval?')
                ->modalDescription(fn (): string => EducatorAccessRequest::isApprovalRequired()
                    ? 'Teachers will be able to register and launch a trial workspace immediately without an invite email.'
                    : 'New teachers must request access and use a signed email invite link before creating a workspace.')
                ->action(function (): void {
                    $next = ! EducatorAccessRequest::isApprovalRequired();
                    Setting::setGlobal(EducatorAccessRequest::SETTING_APPROVAL_REQUIRED, $next ? '1' : '0');

                    Notification::make()
                        ->title($next ? 'Approval gate enabled' : 'Approval gate disabled')
                        ->body($next
                            ? 'Educators now require a verified invite link to create a workspace.'
                            : 'Self-serve educator onboarding is now open.')
                        ->success()
                        ->send();
                }),

            Action::make('sendDirectInvite')
                ->label('Send Direct Invite')
                ->icon(Heroicon::OutlinedPaperAirplane)
                ->color('primary')
                ->modalHeading('Invite an educator directly')
                ->modalDescription('Creates an approved invite record and emails a single-use 72-hour setup link bound to this email address.')
                ->schema([
                    TextInput::make('name')
                        ->label('Full name')
                        ->required()
                        ->maxLength(120),
                    TextInput::make('email')
                        ->label('Work or school email')
                        ->email()
                        ->required()
                        ->maxLength(255),
                    TextInput::make('workspace_name')
                        ->label('School or workspace name')
                        ->required()
                        ->maxLength(120),
                    Select::make('school_level')
                        ->label('School level')
                        ->options([
                            Section::SCHOOL_LEVEL_SENIOR_HIGH => 'Senior High School',
                            Section::SCHOOL_LEVEL_COLLEGE => 'College / University',
                        ])
                        ->default(Section::SCHOOL_LEVEL_SENIOR_HIGH)
                        ->required(),
                    Textarea::make('notes')
                        ->label('Internal note (optional)')
                        ->rows(2)
                        ->maxLength(500),
                ])
                ->action(function (array $data): void {
                    $email = strtolower(trim((string) $data['email']));
                    if (User::query()->where('email', $email)->exists()) {
                        Notification::make()
                            ->title('Email already registered')
                            ->body("A user account already exists for {$email}.")
                            ->warning()
                            ->send();

                        return;
                    }

                    $record = EducatorAccessRequest::query()->updateOrCreate(
                        ['email' => $email, 'status' => EducatorAccessRequest::STATUS_PENDING],
                        [
                            'name' => trim((string) $data['name']),
                            'workspace_name' => trim((string) $data['workspace_name']),
                            'school_level' => (string) $data['school_level'],
                            'notes' => filled($data['notes'] ?? null) ? trim((string) $data['notes']) : null,
                        ],
                    );

                    $this->dispatchInviteEmail($record, auth()->user());

                    Notification::make()
                        ->title('Invite email sent')
                        ->body("A 72-hour verified setup link was sent to {$record->email}.")
                        ->success()
                        ->send();
                }),
        ];
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(EducatorAccessRequest::query()->latest())
            ->columns([
                TextColumn::make('created_at')
                    ->label('Requested (PHT)')
                    ->timezone('Asia/Manila')
                    ->dateTime('M j, Y g:i A')
                    ->sortable(),

                TextColumn::make('name')
                    ->label('Educator')
                    ->description(fn (EducatorAccessRequest $record): string => $record->email)
                    ->searchable(['name', 'email'])
                    ->wrap(),

                TextColumn::make('workspace_name')
                    ->label('School / Workspace')
                    ->description(fn (EducatorAccessRequest $record): string => $record->school_level === Section::SCHOOL_LEVEL_COLLEGE
                        ? 'College / University'
                        : 'Senior High School')
                    ->searchable()
                    ->wrap(),

                TextColumn::make('status')
                    ->label('Status')
                    ->badge()
                    ->formatStateUsing(fn (string $state): string => ucfirst($state))
                    ->color(fn (string $state): string => match ($state) {
                        EducatorAccessRequest::STATUS_PENDING => 'warning',
                        EducatorAccessRequest::STATUS_INVITED => 'info',
                        EducatorAccessRequest::STATUS_COMPLETED => 'success',
                        EducatorAccessRequest::STATUS_REJECTED => 'danger',
                        default => 'gray',
                    }),

                TextColumn::make('invite_expires_at')
                    ->label('Invite Expires (PHT)')
                    ->timezone('Asia/Manila')
                    ->dateTime('M j, g:i A')
                    ->placeholder('—')
                    ->toggleable(),

                TextColumn::make('notes')
                    ->label('Notes')
                    ->limit(40)
                    ->placeholder('—')
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('status')
                    ->options([
                        EducatorAccessRequest::STATUS_PENDING => 'Pending',
                        EducatorAccessRequest::STATUS_INVITED => 'Invited',
                        EducatorAccessRequest::STATUS_COMPLETED => 'Completed',
                        EducatorAccessRequest::STATUS_REJECTED => 'Rejected',
                    ]),
            ])
            ->recordActions([
                Action::make('approveAndSend')
                    ->label('Approve & Send Email')
                    ->icon(Heroicon::OutlinedEnvelope)
                    ->color('success')
                    ->visible(fn (EducatorAccessRequest $record): bool => $record->status === EducatorAccessRequest::STATUS_PENDING)
                    ->requiresConfirmation()
                    ->modalHeading('Approve educator & send invite email?')
                    ->modalDescription(fn (EducatorAccessRequest $record): string => "This emails a single-use 72-hour verified setup link to {$record->email} for {$record->workspace_name}.")
                    ->action(function (EducatorAccessRequest $record): void {
                        $this->dispatchInviteEmail($record, auth()->user());

                        Notification::make()
                            ->title('Verification email sent')
                            ->body("Sent a 72-hour setup link to {$record->email}.")
                            ->success()
                            ->send();
                    }),

                Action::make('resendEmail')
                    ->label('Resend Email')
                    ->icon(Heroicon::OutlinedPaperAirplane)
                    ->color('info')
                    ->visible(fn (EducatorAccessRequest $record): bool => $record->status === EducatorAccessRequest::STATUS_INVITED)
                    ->requiresConfirmation()
                    ->modalHeading('Resend verified invite link?')
                    ->modalDescription(fn (EducatorAccessRequest $record): string => "Generates a fresh 72-hour link (invalidating the previous one) and emails it to {$record->email}.")
                    ->action(function (EducatorAccessRequest $record): void {
                        $this->dispatchInviteEmail($record, auth()->user());

                        Notification::make()
                            ->title('Invite email resent')
                            ->body("A fresh 72-hour setup link was sent to {$record->email}.")
                            ->success()
                            ->send();
                    }),

                Action::make('copyInviteLink')
                    ->label('View Link')
                    ->icon(Heroicon::OutlinedLink)
                    ->color('gray')
                    ->visible(fn (EducatorAccessRequest $record): bool => $record->isInviteValid())
                    ->modalHeading('Verified educator invite link')
                    ->modalDescription('Share this single-use link directly with the educator if they did not receive the email.')
                    ->modalSubmitAction(false)
                    ->modalCancelActionLabel('Close')
                    ->fillForm(fn (EducatorAccessRequest $record): array => [
                        'invite_url' => (string) $record->inviteUrl(),
                    ])
                    ->schema([
                        TextInput::make('invite_url')
                            ->label('Signed Invite URL')
                            ->readOnly()
                            ->copyable(copyMessage: 'Invite link copied'),
                    ]),

                Action::make('reject')
                    ->label('Reject')
                    ->icon(Heroicon::OutlinedXCircle)
                    ->color('danger')
                    ->visible(fn (EducatorAccessRequest $record): bool => in_array($record->status, [
                        EducatorAccessRequest::STATUS_PENDING,
                        EducatorAccessRequest::STATUS_INVITED,
                    ], true))
                    ->schema([
                        Textarea::make('rejection_reason')
                            ->label('Reason (optional, internal note)')
                            ->rows(2)
                            ->maxLength(500),
                    ])
                    ->action(function (EducatorAccessRequest $record, array $data): void {
                        $record->forceFill([
                            'status' => EducatorAccessRequest::STATUS_REJECTED,
                            'invite_token' => null,
                            'invite_expires_at' => null,
                            'rejected_at' => CarbonImmutable::now(),
                            'rejection_reason' => filled($data['rejection_reason'] ?? null)
                                ? trim((string) $data['rejection_reason'])
                                : null,
                        ])->save();

                        Notification::make()
                            ->title('Request rejected')
                            ->body("Rejected access request from {$record->email}.")
                            ->warning()
                            ->send();
                    }),
            ])
            ->defaultSort('created_at', 'desc')
            ->emptyStateHeading('No educator access requests yet')
            ->emptyStateDescription('Teachers who request access from /educator/onboarding will appear here for approval.');
    }

    private function dispatchInviteEmail(EducatorAccessRequest $record, User $superAdmin): void
    {
        $inviteUrl = $record->issueInvite($superAdmin);

        Mail::to($record->email)->queue(new EducatorAccessInviteMail($record, $inviteUrl));
    }
}
