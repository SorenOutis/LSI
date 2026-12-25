<x-filament-panels::page>
    <div class="space-y-6">
        <div class="fi-section rounded-xl p-5">
            <div class="flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
                <div class="w-full sm:max-w-md">
                    <label for="selected-course-select" class="mb-1.5 block text-sm font-medium text-gray-900 dark:text-white">
                        Select Course
                    </label>
                    <select
                        id="selected-course-select"
                        wire:model.live="selectedCourseId"
                        class="fi-select-input block w-full rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm text-gray-900 shadow-xs focus:border-primary-500 focus:ring-2 focus:ring-primary-500/20 dark:border-white/10 dark:bg-gray-900 dark:text-white"
                    >
                        @forelse ($this->courses as $course)
                            <option value="{{ $course->id }}">
                                {{ $course->name }}{{ $course->is_published ? '' : ' (Draft)' }}
                            </option>
                        @empty
                            <option value="">No courses available</option>
                        @endforelse
                    </select>
                </div>

                @if ($this->selectedCourse)
                    @php($summary = $this->summary)
                    <div class="grid grid-cols-2 gap-3 sm:grid-cols-4">
                        <div class="rounded-lg border border-gray-200/80 bg-white/70 px-3.5 py-2 dark:border-white/10 dark:bg-white/5">
                            <p class="text-[11px] font-medium text-gray-500 uppercase dark:text-gray-400">Students</p>
                            <p class="text-lg font-semibold tabular-nums text-gray-900 dark:text-white">{{ $summary['totalStudents'] }}</p>
                        </div>
                        <div class="rounded-lg border border-gray-200/80 bg-white/70 px-3.5 py-2 dark:border-white/10 dark:bg-white/5">
                            <p class="text-[11px] font-medium text-gray-500 uppercase dark:text-gray-400">Completed</p>
                            <p class="text-lg font-semibold tabular-nums text-emerald-600 dark:text-emerald-400">{{ $summary['completedCount'] }}</p>
                        </div>
                        <div class="rounded-lg border border-gray-200/80 bg-white/70 px-3.5 py-2 dark:border-white/10 dark:bg-white/5">
                            <p class="text-[11px] font-medium text-gray-500 uppercase dark:text-gray-400">Released</p>
                            <p class="text-lg font-semibold tabular-nums text-emerald-600 dark:text-emerald-400">{{ $summary['releasedCount'] }}</p>
                        </div>
                        <div class="rounded-lg border border-gray-200/80 bg-white/70 px-3.5 py-2 dark:border-white/10 dark:bg-white/5">
                            <p class="text-[11px] font-medium text-gray-500 uppercase dark:text-gray-400">Pending Pay</p>
                            <p class="text-lg font-semibold tabular-nums text-amber-600 dark:text-amber-400">{{ $summary['pendingPaymentCount'] }}</p>
                        </div>
                    </div>
                @endif
            </div>
        </div>

        {{ $this->table }}
    </div>
</x-filament-panels::page>
