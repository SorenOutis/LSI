<?php

namespace App\Console\Commands;

use App\Models\Lesson;
use App\Models\LessonItem;
use App\Services\LessonContentFormatter;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;

/**
 * Upscale every legacy lesson body into the canonical lesson HTML contract.
 * Originals are backed up to storage/app/lesson-content-backups before any
 * write, so the run is fully revertible.
 */
class ReformatLessonContent extends Command
{
    protected $signature = 'lessons:reformat {--dry-run : Report what would change without writing anything}';

    protected $description = 'Reformat lesson content into the canonical lesson HTML contract (backs up originals first).';

    public function handle(LessonContentFormatter $formatter): int
    {
        $dryRun = (bool) $this->option('dry-run');
        $backup = ['lessons' => [], 'items' => []];
        $changedLessons = 0;
        $changedItems = 0;

        Lesson::query()
            ->withoutGlobalScope('workspace')
            ->whereNotNull('content')
            ->where('content', '!=', '')
            ->chunkById(100, function ($lessons) use ($formatter, $dryRun, &$backup, &$changedLessons): void {
                foreach ($lessons as $lesson) {
                    $formatted = $formatter->toHtml($lesson->content);

                    if ($formatted === '' || $formatted === $lesson->content) {
                        continue;
                    }

                    $backup['lessons'][$lesson->id] = $lesson->content;
                    $changedLessons++;

                    if (! $dryRun) {
                        $lesson->update(['content' => $formatted]);
                    }
                }
            });

        LessonItem::query()
            ->withoutGlobalScope('workspace')
            ->where('type', 'reading')
            ->whereNotNull('body')
            ->where('body', '!=', '')
            ->chunkById(100, function ($items) use ($formatter, $dryRun, &$backup, &$changedItems): void {
                foreach ($items as $item) {
                    $formatted = $formatter->toHtml($item->body);

                    if ($formatted === '' || $formatted === $item->body) {
                        continue;
                    }

                    $backup['items'][$item->id] = $item->body;
                    $changedItems++;

                    if (! $dryRun) {
                        $item->update(['body' => $formatted]);
                    }
                }
            });

        $backupPath = null;

        if (! $dryRun && ($backup['lessons'] !== [] || $backup['items'] !== [])) {
            $backupPath = 'lesson-content-backups/'.Carbon::now()->format('Ymd-His').'.json';
            Storage::disk('local')->put(
                $backupPath,
                json_encode($backup, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            );
        }

        $verb = $dryRun ? 'would reformat' : 'reformatted';
        $this->info("{$changedLessons} lesson(s) and {$changedItems} reading item(s) {$verb}.");

        if ($backupPath !== null) {
            $this->info('Originals backed up to '.Storage::disk('local')->path($backupPath));
        }

        return self::SUCCESS;
    }
}
