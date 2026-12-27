<?php

namespace App\Filament\Pages;

use App\Filament\Resources\Users\UserResource;
use App\Models\Course;
use App\Models\CourseCertificate;
use App\Models\CourseModule;
use App\Models\Lesson;
use App\Models\LessonUserProgress;
use App\Models\Section as StudentSection;
use App\Models\User;
use App\Services\CourseCertificateService;
use App\Support\PaymentPricing;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use UnitEnum;

class StudentCourseProgress extends Page implements HasTable
{
    use InteractsWithTable;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-academic-cap';

    protected static string|UnitEnum|null $navigationGroup = 'Academics';

    protected static ?int $navigationSort = 3;

    protected static ?string $title = 'Student Course Progress';

    protected static ?string $navigationLabel = 'Student Progress';

    protected static ?string $slug = 'student-course-progress';

    protected string $view = 'filament.pages.student-course-progress';

    public ?int $selectedCourseId = null;

    public static function canAccess(): bool
    {
        return (bool) Filament::auth()->user()?->isSuperAdmin();
    }

    public function mount(): void
    {
        $firstCourse = Course::query()
            ->orderBy('name')
            ->first(['id']);

        $this->selectedCourseId = $firstCourse?->id;
    }

    public function updatedSelectedCourseId(): void
    {
        $this->resetTable();
    }

    /**
     * @return Collection<int, Course>
     */
    public function getCoursesProperty(): Collection
    {
        return Course::query()
            ->orderBy('name')
            ->get(['id', 'name', 'is_published']);
    }

    public function getSelectedCourseProperty(): ?Course
    {
        if (! $this->selectedCourseId) {
            return null;
        }

        return Course::query()->find($this->selectedCourseId);
    }

    /**
     * @return array{totalStudents: int, totalLessons: int, completedCount: int, releasedCount: int, pendingPaymentCount: int}
     */
    public function getSummaryProperty(): array
    {
        $course = $this->selectedCourse;

        if ($course === null) {
            return [
                'totalStudents' => 0,
                'totalLessons' => 0,
                'completedCount' => 0,
                'releasedCount' => 0,
                'pendingPaymentCount' => 0,
            ];
        }

        $lessonIds = $this->publishedLessonIdsFor($course);
        $totalLessons = $lessonIds->count();
        $students = UserResource::getEloquentQuery()->get(['id', 'is_admin', 'has_paid_course_access']);
        $studentIds = $students->pluck('id');

        $completedCounts = $totalLessons > 0 && $studentIds->isNotEmpty()
            ? LessonUserProgress::query()
                ->whereIn('user_id', $studentIds)
                ->whereIn('lesson_id', $lessonIds)
                ->where('completed', true)
                ->selectRaw('user_id, COUNT(*) as completed_count')
                ->groupBy('user_id')
                ->pluck('completed_count', 'user_id')
            : collect();

        $certificates = $studentIds->isNotEmpty()
            ? CourseCertificate::withoutGlobalScope('workspace')
                ->where('course_id', $course->id)
                ->whereIn('user_id', $studentIds)
                ->get()
                ->keyBy('user_id')
            : collect();

        $completedCount = 0;
        $releasedCount = 0;
        $pendingPaymentCount = 0;

        foreach ($students as $student) {
            if ($totalLessons > 0 && (int) ($completedCounts[$student->id] ?? 0) >= $totalLessons) {
                $completedCount++;
            }

            /** @var CourseCertificate|null $cert */
            $cert = $certificates->get($student->id);

            if ($cert !== null) {
                if ($cert->isReleasedFor($student)) {
                    $releasedCount++;
                } else {
                    $pendingPaymentCount++;
                }
            }
        }

        return [
            'totalStudents' => $students->count(),
            'totalLessons' => $totalLessons,
            'completedCount' => $completedCount,
            'releasedCount' => $releasedCount,
            'pendingPaymentCount' => $pendingPaymentCount,
        ];
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(fn (): Builder => UserResource::getEloquentQuery()->with(['sections']))
            ->defaultSort('name')
            ->columns([
                TextColumn::make('name')
                    ->label('Student')
                    ->state(fn (User $record): string => app(CourseCertificateService::class)->resolveStudentName($record))
                    ->description(fn (User $record): string => (string) $record->email)
                    ->searchable(['first_name', 'last_name', 'name', 'email'])
                    ->sortable(),
                TextColumn::make('sections')
                    ->label('Section')
                    ->badge()
                    ->color('info')
                    ->state(function (User $record): array {
                        $names = $record->sections->pluck('name')->all();

                        return $names !== [] ? $names : ['Guest'];
                    }),
                TextColumn::make('progress')
                    ->label('Progress')
                    ->badge()
                    ->color(function (User $record): string {
                        $pct = $this->progressFor($record)['percent'];

                        return match (true) {
                            $pct >= 100 => 'success',
                            $pct > 0 => 'info',
                            default => 'gray',
                        };
                    })
                    ->state(function (User $record): string {
                        $p = $this->progressFor($record);

                        return "{$p['completed']} / {$p['total']} lessons ({$p['percent']}%)";
                    }),
                TextColumn::make('certificate_status')
                    ->label('Certificate')
                    ->badge()
                    ->color(function (User $record): string {
                        $cert = $this->certificateFor($record);

                        if ($cert === null) {
                            return 'gray';
                        }

                        return $cert->isReleasedFor($record) ? 'success' : 'warning';
                    })
                    ->state(function (User $record): string {
                        $cert = $this->certificateFor($record);

                        if ($cert === null) {
                            return 'Not Earned';
                        }

                        return $cert->isReleasedFor($record) ? 'Released' : 'Pending Payment';
                    }),
            ])
            ->filters([
                SelectFilter::make('section_id')
                    ->label('Section')
                    ->options(fn (): array => StudentSection::query()->orderBy('name')->pluck('name', 'id')->all())
                    ->query(function (Builder $query, array $data): Builder {
                        if (blank($data['value'] ?? null)) {
                            return $query;
                        }

                        return $query->whereHas('sections', fn (Builder $sectionQuery): Builder => $sectionQuery->where('sections.id', $data['value']));
                    }),
            ])
            ->recordActions([
                Action::make('finishAndIssue')
                    ->label('Finish & Issue')
                    ->icon('heroicon-o-check-badge')
                    ->color('primary')
                    ->visible(fn (): bool => $this->selectedCourse !== null)
                    ->modalHeading(fn (User $record): string => 'Finish Course for '.app(CourseCertificateService::class)->resolveStudentName($record))
                    ->modalDescription(fn (): string => 'Marks all published lessons completed for '.($this->selectedCourse?->name ?? 'this course').' and issues or updates their certificate.')
                    ->schema([
                        Select::make('payment_mode')
                            ->label('Certificate Payment Requirement')
                            ->options(function (): array {
                                $price = PaymentPricing::certificateReleasePriceLabel($this->selectedCourse);

                                return [
                                    'require_payment' => "Student must pay {$price} to release (watermarked preview)",
                                    'waive_payment' => 'Release free immediately (no payment required)',
                                ];
                            })
                            ->default('require_payment')
                            ->required(),
                    ])
                    ->action(function (User $record, array $data): void {
                        $course = $this->selectedCourse;

                        if ($course === null) {
                            return;
                        }

                        $requirePayment = ($data['payment_mode'] ?? 'require_payment') === 'require_payment';
                        $certificate = app(CourseCertificateService::class)->completeCourseForStudent(
                            $record,
                            $course,
                            $requirePayment,
                        );

                        $body = $certificate === null
                            ? 'All lessons marked completed. (Certificates are disabled for this course.)'
                            : ($requirePayment
                                ? "Course completed and certificate {$certificate->certificate_code} issued — pending student payment."
                                : "Course completed and certificate {$certificate->certificate_code} released free.");

                        Notification::make()
                            ->title('Course updated')
                            ->body($body)
                            ->success()
                            ->send();
                    }),
                Action::make('releaseFree')
                    ->label('Release Free')
                    ->icon('heroicon-o-lock-open')
                    ->color('success')
                    ->visible(function (User $record): bool {
                        $cert = $this->certificateFor($record);

                        return $cert !== null && ! $cert->isReleasedFor($record);
                    })
                    ->requiresConfirmation()
                    ->modalHeading('Release Certificate Without Payment')
                    ->modalDescription('Removes the watermark immediately and unlocks clean PNG download, printing, and full QR verification for this student.')
                    ->action(function (User $record): void {
                        $cert = $this->certificateFor($record);

                        if ($cert === null) {
                            return;
                        }

                        app(CourseCertificateService::class)->applyReleaseMode($cert, requirePayment: false);

                        Notification::make()
                            ->title('Certificate released')
                            ->body("Certificate {$cert->certificate_code} is now free to download.")
                            ->success()
                            ->send();
                    }),
                Action::make('requirePayment')
                    ->label('Require Payment')
                    ->icon('heroicon-o-lock-closed')
                    ->color('warning')
                    ->visible(function (User $record): bool {
                        $cert = $this->certificateFor($record);

                        return $cert !== null && $cert->isReleasedFor($record);
                    })
                    ->requiresConfirmation()
                    ->modalHeading('Require Payment to Release')
                    ->modalDescription('Resets this certificate back to a watermarked preview and blocks downloads until the student completes payment.')
                    ->action(function (User $record): void {
                        $cert = $this->certificateFor($record);

                        if ($cert === null) {
                            return;
                        }

                        app(CourseCertificateService::class)->applyReleaseMode($cert, requirePayment: true);

                        Notification::make()
                            ->title('Payment required')
                            ->body("Certificate {$cert->certificate_code} now requires payment before download.")
                            ->warning()
                            ->send();
                    }),
            ]);
    }

    /**
     * @return Collection<int, int>
     */
    private function publishedLessonIdsFor(Course $course): Collection
    {
        $moduleIds = CourseModule::withoutGlobalScope('workspace')
            ->where('course_id', $course->id)
            ->pluck('id');

        return Lesson::withoutGlobalScope('workspace')
            ->where('is_published', true)
            ->whereIn('course_module_id', $moduleIds)
            ->pluck('id')
            ->map(fn ($id): int => (int) $id);
    }

    /**
     * @return array{completed: int, total: int, percent: int}
     */
    private function progressFor(User $student): array
    {
        $course = $this->selectedCourse;

        if ($course === null) {
            return ['completed' => 0, 'total' => 0, 'percent' => 0];
        }

        $lessonIds = $this->publishedLessonIdsFor($course);
        $total = $lessonIds->count();

        if ($total === 0) {
            return ['completed' => 0, 'total' => 0, 'percent' => 0];
        }

        $completed = LessonUserProgress::query()
            ->where('user_id', $student->id)
            ->whereIn('lesson_id', $lessonIds)
            ->where('completed', true)
            ->count();

        return [
            'completed' => $completed,
            'total' => $total,
            'percent' => (int) min(100, round(($completed / $total) * 100)),
        ];
    }

    private function certificateFor(User $student): ?CourseCertificate
    {
        if (! $this->selectedCourseId) {
            return null;
        }

        return CourseCertificate::withoutGlobalScope('workspace')
            ->with(['course', 'user'])
            ->where('user_id', $student->id)
            ->where('course_id', $this->selectedCourseId)
            ->first();
    }
}
