<?php

namespace App\Console\Commands\DayEnd;

use App\Models\ScheduledTask;
use App\Models\ScheduledTaskRun;
use App\Services\DayEnd\DayEndRunner;
use App\Support\DayEnd\TaskCatalog;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('day-end:run
    {task? : One job: its id from Settings → Day-end run, or its key (e.g. snapshot-rebuild); omit to run every enabled day-end step}
    {--supplier_id= : Limit to this company (only jobs that can be limited to one company)}')]
#[Description('Run the day-end run, or one of its jobs, now from the terminal. Recorded in the run history like a Run now from the page.')]
class DayEndRun extends Command
{
    public function handle(DayEndRunner $runner): int
    {
        $supplierId = $this->option('supplier_id') !== null ? (int) $this->option('supplier_id') : null;

        if ($this->argument('task') === null) {
            $runs = $runner->queueDayEnd('manual', onlySupplierId: $supplierId);
            $runner->executeAll($runs, DayEndRunner::stopOnFailure());
        } else {
            $task = $this->findTask((string) $this->argument('task'));

            if ($task === null) {
                $this->error('No such job. Use an id from Settings → Day-end run, or a key: '.implode(', ', TaskCatalog::keys()).'.');

                return self::FAILURE;
            }

            $runs = collect([$runner->execute($runner->queue($task, 'manual', supplierId: $supplierId))]);
        }

        $this->table(['Job', 'Command', 'Status', 'Seconds'], $runs->map(fn (ScheduledTaskRun $run) => [
            $run->name(), $run->command_line, $run->fresh()->status, round(($run->fresh()->duration_ms ?? 0) / 1000, 1),
        ])->all());

        return $runs->contains(fn (ScheduledTaskRun $run) => $run->fresh()->status === ScheduledTaskRun::FAILED) ? self::FAILURE : self::SUCCESS;
    }

    /**
     * A job by id, or by key: the shared (not company) job with that key, the day-end step first.
     */
    private function findTask(string $task): ?ScheduledTask
    {
        if (ctype_digit($task)) {
            return ScheduledTask::find((int) $task);
        }

        return ScheduledTask::query()->where('catalog_key', $task)->whereNull('supplier_id')
            ->orderByRaw('mode = ? desc', [ScheduledTask::MODE_DAY_END])->orderBy('sort_order')->first();
    }
}
