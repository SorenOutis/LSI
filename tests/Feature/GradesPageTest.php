<?php

use App\Models\Grade;
use App\Models\Section;
use App\Models\User;

function recordGrade(User $student, User $admin, Section $section, string $period, float $score): void
{
    Grade::create([
        'user_id' => $student->id,
        'section_id' => $section->id,
        'subject' => $section->name,
        'period' => $period,
        'score' => $score,
        'max_score' => 100,
        'recorded_by' => $admin->id,
    ]);
}

it('marks partial grades as current rather than final', function () {
    $admin = User::factory()->admin()->create();
    $this->actingAs($admin);

    $section = Section::factory()->create([
        'name' => 'Mathematics',
        'school_level' => Section::SCHOOL_LEVEL_COLLEGE,
    ]);
    $student = User::factory()->create();
    $student->sections()->attach($section->id);

    recordGrade($student, $admin, $section, 'Prelim', 90);

    $this->actingAs($student)
        ->getJson(route('api.grades'))
        ->assertOk()
        ->assertJsonPath('subjectGrades.0.currentAverage', 90)
        ->assertJsonPath('subjectGrades.0.semesterGrade', null)
        ->assertJsonPath('subjectGrades.0.gradedPeriods', 1)
        ->assertJsonPath('subjectGrades.0.totalPeriods', 3)
        ->assertJsonPath('subjectGrades.0.isComplete', false);
});

it('publishes a final grade only when every required period is graded', function () {
    $admin = User::factory()->admin()->create();
    $this->actingAs($admin);

    $section = Section::factory()->create([
        'name' => 'Science',
        'school_level' => Section::SCHOOL_LEVEL_COLLEGE,
    ]);
    $student = User::factory()->create();
    $student->sections()->attach($section->id);

    recordGrade($student, $admin, $section, 'Prelim', 90);
    recordGrade($student, $admin, $section, 'Midterm', 80);
    recordGrade($student, $admin, $section, 'Final', 85);

    $this->actingAs($student)
        ->getJson(route('api.grades'))
        ->assertOk()
        ->assertJsonPath('subjectGrades.0.currentAverage', 85)
        ->assertJsonPath('subjectGrades.0.semesterGrade', 85)
        ->assertJsonPath('subjectGrades.0.isComplete', true);
});

it('keeps sections with duplicate display names as separate grade rows', function () {
    $admin = User::factory()->admin()->create();
    $this->actingAs($admin);

    $firstSection = Section::factory()->create([
        'name' => 'Special Topics',
        'school_level' => Section::SCHOOL_LEVEL_COLLEGE,
    ]);
    $secondSection = Section::factory()->create([
        'name' => 'Special Topics',
        'school_level' => Section::SCHOOL_LEVEL_COLLEGE,
    ]);
    $student = User::factory()->create();
    $student->sections()->attach([$firstSection->id, $secondSection->id]);

    $this->actingAs($student)
        ->getJson(route('api.grades'))
        ->assertOk()
        ->assertJsonCount(2, 'subjectGrades');
});

it('rounds half-up final grades like 97.50 to 98', function () {
    $admin = User::factory()->admin()->create();
    $this->actingAs($admin);

    $section = Section::factory()->create([
        'name' => 'Grade 11 - STEM',
        'school_level' => Section::SCHOOL_LEVEL_SENIOR_HIGH,
    ]);
    $student = User::factory()->create();
    $student->sections()->attach($section->id);

    recordGrade($student, $admin, $section, 'First Semester - 1st Quarter Grade', 97);
    recordGrade($student, $admin, $section, 'First Semester - 2nd Quarter Grade', 98);

    $this->actingAs($student)
        ->getJson(route('api.grades'))
        ->assertOk()
        ->assertJsonPath('subjectGrades.0.semesterGrades.0.finalGrade', 98);
});

it('computes weighted College FFG (30% Prelim + 30% Midterm + 40% Final), rounds whole number, and persists FFG row automatically', function () {
    $admin = User::factory()->admin()->create();
    $this->actingAs($admin);

    $section = Section::factory()->create([
        'name' => 'BSBA-2 Computer Application',
        'school_level' => Section::SCHOOL_LEVEL_COLLEGE,
    ]);
    $student = User::factory()->create();
    $student->sections()->attach($section->id);

    // Real sample values from BSBA-2 Computer Application.xls: 94.78*0.3 + 93.40*0.3 + 94.32*0.4 = 94.182 => 94 (PASSED)
    recordGrade($student, $admin, $section, 'Prelim', 94.78);
    recordGrade($student, $admin, $section, 'Midterm', 93.40);

    expect(Grade::query()->where('user_id', $student->id)->where('section_id', $section->id)->where('period', Section::COLLEGE_PERIOD_FFG)->exists())->toBeFalse();

    $finalGrade = Grade::create([
        'user_id' => $student->id,
        'section_id' => $section->id,
        'subject' => $section->name,
        'period' => 'Final',
        'score' => 94.32,
        'max_score' => 100,
        'recorded_by' => $admin->id,
    ]);

    $persistedFfg = Grade::query()
        ->where('user_id', $student->id)
        ->where('section_id', $section->id)
        ->where('period', Section::COLLEGE_PERIOD_FFG)
        ->first();

    expect($persistedFfg)->not->toBeNull()
        ->and((float) $persistedFfg->score)->toEqual(94.0)
        ->and($persistedFfg->remarks)->toBe('OUTSTANDING');

    $this->actingAs($student)
        ->getJson(route('api.grades'))
        ->assertOk()
        ->assertJsonPath('subjectGrades.0.semesterGrade', 94)
        ->assertJsonPath('subjectGrades.0.currentAverage', 94)
        ->assertJsonPath('subjectGrades.0.finalRemarks', 'OUTSTANDING')
        ->assertJsonPath('subjectGrades.0.periodWeights.Final', 0.4);

    // Drop period scores below passing: 70*0.3 + 72*0.3 + 70*0.4 = 70.6 => 71 (FAILED)
    Grade::query()->where('user_id', $student->id)->where('section_id', $section->id)->where('period', 'Prelim')->first()?->update(['score' => 70]);
    Grade::query()->where('user_id', $student->id)->where('section_id', $section->id)->where('period', 'Midterm')->first()?->update(['score' => 72]);
    $finalGrade->update(['score' => 70]);

    $persistedFfg->refresh();
    expect((float) $persistedFfg->score)->toEqual(71.0)
        ->and($persistedFfg->remarks)->toBe('FAILED');

    // Deleting a period grade removes the persisted FFG row automatically
    $finalGrade->delete();
    expect(Grade::query()->where('user_id', $student->id)->where('section_id', $section->id)->where('period', Section::COLLEGE_PERIOD_FFG)->exists())->toBeFalse();
});

it('auto-persists SHS Final Semestral Grade rows with half-up rounding and PASSED or FAILED remarks', function () {
    $admin = User::factory()->admin()->create();
    $this->actingAs($admin);

    $section = Section::factory()->create([
        'name' => '12-ICT-A',
        'school_level' => Section::SCHOOL_LEVEL_SENIOR_HIGH,
    ]);
    $student = User::factory()->create();
    $student->sections()->attach($section->id);

    recordGrade($student, $admin, $section, 'First Semester - 1st Quarter Grade', 91);

    expect(
        Grade::query()
            ->where('user_id', $student->id)
            ->where('section_id', $section->id)
            ->where('period', Section::SHS_FIRST_SEMESTER_FINAL)
            ->exists()
    )->toBeFalse();

    $q2 = Grade::create([
        'user_id' => $student->id,
        'section_id' => $section->id,
        'subject' => $section->name,
        'period' => 'First Semester - 2nd Quarter Grade',
        'score' => 92,
        'max_score' => 100,
        'recorded_by' => $admin->id,
    ]);

    // (91 + 92) / 2 = 91.5 => 92 (PASSED)
    $persistedFinal = Grade::query()
        ->where('user_id', $student->id)
        ->where('section_id', $section->id)
        ->where('period', Section::SHS_FIRST_SEMESTER_FINAL)
        ->first();

    expect($persistedFinal)->not->toBeNull()
        ->and((float) $persistedFinal->score)->toEqual(92.0)
        ->and($persistedFinal->remarks)->toBe('PASSED');

    $this->actingAs($student)
        ->getJson(route('api.grades'))
        ->assertOk()
        ->assertJsonCount(1, 'subjectGrades.0.semesterGrades')
        ->assertJsonPath('subjectGrades.0.totalPeriods', 2)
        ->assertJsonPath('subjectGrades.0.isComplete', true)
        ->assertJsonPath('subjectGrades.0.currentAverage', 92)
        ->assertJsonPath('subjectGrades.0.semesterGrade', 92)
        ->assertJsonPath('subjectGrades.0.finalRemarks', 'PASSED')
        ->assertJsonPath('subjectGrades.0.semesterGrades.0.finalGrade', 92)
        ->assertJsonPath('subjectGrades.0.semesterGrades.0.finalRemarks', 'PASSED');

    // Drop quarters below passing: (72 + 74) / 2 = 73 => FAILED
    Grade::query()
        ->where('user_id', $student->id)
        ->where('section_id', $section->id)
        ->where('period', 'First Semester - 1st Quarter Grade')
        ->first()?->update(['score' => 72]);
    $q2->update(['score' => 74]);

    $persistedFinal->refresh();
    expect((float) $persistedFinal->score)->toEqual(73.0)
        ->and($persistedFinal->remarks)->toBe('FAILED');

    $this->actingAs($student)
        ->getJson(route('api.grades'))
        ->assertOk()
        ->assertJsonPath('subjectGrades.0.semesterGrades.0.finalGrade', 73)
        ->assertJsonPath('subjectGrades.0.semesterGrades.0.finalRemarks', 'FAILED');

    $q2->delete();
    expect(
        Grade::query()
            ->where('user_id', $student->id)
            ->where('section_id', $section->id)
            ->where('period', Section::SHS_FIRST_SEMESTER_FINAL)
            ->exists()
    )->toBeFalse();
});
