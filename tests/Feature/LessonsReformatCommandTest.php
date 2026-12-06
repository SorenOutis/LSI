<?php

use App\Models\Course;
use App\Models\CourseModule;
use App\Models\Lesson;
use App\Models\LessonItem;
use App\Models\Workspace;
use Illuminate\Support\Facades\Storage;

beforeEach(function (): void {
    Storage::fake('local');

    $this->workspace = Workspace::factory()->create();
    $this->course = Course::factory()->forWorkspace($this->workspace)->create();
    $this->module = CourseModule::factory()->forCourse($this->course)->create();
});

it('reformats legacy lesson content and reading item bodies, backing up the originals', function () {
    $legacy = "Bits and binary place value\nA bit is the smallest unit of digital information: it is either 0 or 1. Eight bits make a byte.\nBinary:  1  1  0\nPlace value:  4  2  1";
    $legacyItem = '<p>Convert decimal to binary</p><p>Find the largest power of two that fits, subtract it, and repeat with smaller powers until nothing is left.</p>';

    $lesson = Lesson::factory()->forModule($this->module)->create(['content' => $legacy]);
    $item = LessonItem::factory()->forLesson($lesson)->create(['body' => $legacyItem]);

    $this->artisan('lessons:reformat')->assertSuccessful();

    expect($lesson->refresh()->content)
        ->toContain('<h2 id="bits-and-binary-place-value">')
        ->toContain('<div class="table-wrap"><table>')
        ->toContain('<td>Binary</td>')
        ->and($item->refresh()->body)
        ->toContain('<h2 id="convert-decimal-to-binary">');

    $backups = Storage::disk('local')->files('lesson-content-backups');
    expect($backups)->toHaveCount(1);

    $payload = json_decode(Storage::disk('local')->get($backups[0]), true);

    expect($payload['lessons'])->toHaveKey((string) $lesson->id)
        ->and($payload['items'])->toHaveKey((string) $item->id)
        ->and($payload['lessons'][(string) $lesson->id])->toBe($legacy)
        ->and($payload['items'][(string) $item->id])->toBe($legacyItem);
});

it('reports without writing anything in dry-run mode', function () {
    $legacy = "Bits and binary place value\nA bit is the smallest unit of digital information: it is either 0 or 1.";
    $lesson = Lesson::factory()->forModule($this->module)->create(['content' => $legacy]);

    $this->artisan('lessons:reformat --dry-run')->assertSuccessful();

    expect($lesson->refresh()->content)->toBe($legacy)
        ->and(Storage::disk('local')->files('lesson-content-backups'))->toBe([]);
});

it('leaves already canonical content untouched', function () {
    $canonical = '<h2 id="bits">Bits</h2><p>A bit is either 0 or 1.</p>';
    $lesson = Lesson::factory()->forModule($this->module)->create(['content' => $canonical]);

    $this->artisan('lessons:reformat')->assertSuccessful();

    expect($lesson->refresh()->content)->toBe($canonical)
        ->and(Storage::disk('local')->files('lesson-content-backups'))->toBe([]);
});
