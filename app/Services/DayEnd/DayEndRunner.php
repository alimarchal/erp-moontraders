<?php

namespace App\Services\DayEnd;

use App\Models\AppSetting;
use App\Models\ScheduledTask;
use App\Models\ScheduledTaskRun;
use App\Models\User;
use App\Support\DayEnd\TaskCatalog;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Symfony\Component\Console\Output\BufferedOutput;

/**
 * Starts Day-end run jobs and records every run. The nightly scheduler (day-end:tick), the
 * Run now buttons and the day-end:run command all go through here, so a job started by hand and
 * one started at night are locked, logged and shown the same way.
 */
class DayEndRunner
{
    /** Minutes after its time in which a missed nightly start is still made up (server was down, cron late). */
    public const CATCH_UP_MINUTES = 60;

    /** Longest output kept per run; the start and the end are kept when it is longer. */
    private const OUTPUT_LIMIT = 60000;

    public const HEARTBEAT_KEY = 'scheduler.heartbeat_at';

    public static function dayEndTime(): string
    {
        return (string) AppSetting::valueOf('day_end.time', '23:40');
    }

    public static function dayEndEnabled(): bool
    {
        return AppSetting::valueOf('day_end.enabled', '1') === '1';
    }

    public static function stopOnFailure(): bool
    {
        return AppSetting::valueOf('day_end.stop_on_failure', '0') === '1';
    }

    /**
     * Record a queued run of one task. Nothing runs until {@see execute()}.
     *
     * @param  array<string, mixed>|null  $options  Options for this run only (Run now); null uses the task's own.
     */
    public function queue(ScheduledTask $task, string $trigger, ?User $user = null, ?int $supplierId = null, ?array $options = null, ?string $batch = null): ScheduledTaskRun
    {
        $key = $task->catalog_key;
        $values = $options === null ? $task->effectiveOptions() : TaskCatalog::clean($key, $options, manual: true);
        $supplierId = TaskCatalog::get($key)['company_scoped'] ? ($supplierId ?? $task->supplier_id) : null;
        $parameters = TaskCatalog::parameters($key, $values, $supplierId);

        return ScheduledTaskRun::create([
            'scheduled_task_id' => $task->id,
            'catalog_key' => $key,
            'command_line' => Str::limit(TaskCatalog::commandLine($key, $parameters), 495),
            'parameters' => $parameters,
            'supplier_id' => $supplierId,
            'batch' => $batch,
            'trigger' => $trigger,
            'triggered_by' => $user?->id,
            'status' => ScheduledTaskRun::QUEUED,
        ]);
    }

    /**
     * Record a queued run of every enabled day-end step, in order. Given a company, only the steps
     * that can be limited to one company are queued, each limited to it.
     *
     * @return Collection<int, ScheduledTaskRun>
     */
    public function queueDayEnd(string $trigger, ?User $user = null, ?int $onlySupplierId = null): Collection
    {
        $batch = (string) Str::uuid();

        return ScheduledTask::query()->dayEnd()->where('is_enabled', true)
            ->visibleToSupplier($onlySupplierId)
            ->get()
            ->map(fn (ScheduledTask $task) => $this->queue($task, $trigger, $user, $onlySupplierId, batch: $batch));
    }

    /**
     * Run queued runs one after another. With stop on failure, the steps after a failed one are
     * marked skipped instead of run.
     *
     * @param  Collection<int, ScheduledTaskRun>  $runs
     */
    public function executeAll(Collection $runs, bool $stopOnFailure = false): void
    {
        $failed = false;

        foreach ($runs as $run) {
            $run->refresh();

            if ($run->status !== ScheduledTaskRun::QUEUED) {
                continue;
            }

            if ($failed && $stopOnFailure) {
                $run->update(['status' => ScheduledTaskRun::SKIPPED, 'finished_at' => now(), 'output' => 'Skipped: an earlier step of this day-end run failed and "Stop at the first failure" is on.']);

                continue;
            }

            $failed = $this->execute($run)->status === ScheduledTaskRun::FAILED || $failed;
        }
    }

    /**
     * Run one queued run now, in this process, and record how it ended. Two runs of the same job
     * never overlap: the second is recorded as skipped.
     */
    public function execute(ScheduledTaskRun $run): ScheduledTaskRun
    {
        $definition = TaskCatalog::get($run->catalog_key);
        $lock = Cache::lock('day-end-task:'.$run->catalog_key, $definition['timeout'] * 60);

        if (! $lock->get()) {
            $run->update([
                'status' => ScheduledTaskRun::SKIPPED,
                'finished_at' => now(),
                'output' => 'Skipped: this job was already running, started elsewhere. It was not started twice.',
            ]);

            return $run;
        }

        @set_time_limit(0);
        ignore_user_abort(true);

        $startedAt = now();
        $run->update(['status' => ScheduledTaskRun::RUNNING, 'started_at' => $startedAt]);
        $buffer = new BufferedOutput;
        $transactionLevel = DB::transactionLevel();
        $inTransaction = (bool) ($definition['writes'] ?? false);

        try {
            if ($inTransaction) {
                DB::beginTransaction();
            }

            $exitCode = Artisan::call($definition['command'], $run->parameters ?? [], $buffer);
            $output = $buffer->fetch();

            // A non-zero exit here is a finished job reporting a problem (a check that found a
            // gap, a rebuild that left some products alone): what it did write is complete.
            if ($inTransaction) {
                DB::commit();
            }
        } catch (\Throwable $e) {
            $exitCode = 1;
            $output = $buffer->fetch()."\n".get_class($e).': '.$e->getMessage();
            Log::error('Day-end job failed', ['run' => $run->id, 'command' => $run->command_line, 'error' => $e->getMessage()]);

            // Undo everything the job wrote, including a transaction of its own left open.
            while (DB::transactionLevel() > $transactionLevel) {
                DB::rollBack();
            }

            if ($inTransaction) {
                $output .= "\n\nNothing it changed was kept: the whole run was rolled back.";
            }
        } finally {
            $lock->release();
        }

        while (DB::transactionLevel() > $transactionLevel) {
            DB::rollBack();
        }

        $run->update([
            'status' => $exitCode === 0 ? ScheduledTaskRun::SUCCEEDED : ScheduledTaskRun::FAILED,
            'exit_code' => $exitCode,
            'output' => $this->trimOutput($output),
            'finished_at' => now(),
            'duration_ms' => (int) $startedAt->diffInMilliseconds(now()),
        ]);

        return $run;
    }

    /**
     * Called every minute by the scheduler: starts the day-end run and every own-time job whose
     * time has come and that has not been started for that day yet. A start missed by up to
     * {@see CATCH_UP_MINUTES} (cron late, server restarted) is made up. Each start is claimed
     * with one conditional update, so two schedulers running at once never start a job twice.
     *
     * @return array{day_end: bool, tasks: list<string>}
     */
    public function tick(?Carbon $now = null): array
    {
        $now ??= now();
        Cache::forever(self::HEARTBEAT_KEY, $now->toIso8601String());
        $started = ['day_end' => false, 'tasks' => []];

        ScheduledTaskRun::closeAbandoned();

        if (self::dayEndEnabled() && ($slot = $this->dueSlot(self::dayEndTime(), $now)) && $this->claimDayEnd($slot)) {
            $started['day_end'] = true;
            $this->executeAll($this->queueDayEnd('schedule'), self::stopOnFailure());
        }

        foreach (ScheduledTask::query()->ownTime()->where('is_enabled', true)->get() as $task) {
            $slot = $task->run_time ? $this->dueSlot($task->run_time, $now) : null;

            if ($slot && $this->claimTask($task, $slot)) {
                $started['tasks'][] = $task->catalog_key;
                $this->execute($this->queue($task, 'schedule'));
            }
        }

        return $started;
    }

    /**
     * The day whose start at $time falls in the catch-up window ending now, if any. Yesterday is
     * checked too, so a 23:40 start missed until 00:20 is still made up.
     */
    public function dueSlot(string $time, Carbon $now): ?string
    {
        foreach ([$now->copy(), $now->copy()->subDay()] as $day) {
            $at = Carbon::parse($day->toDateString().' '.$time, $now->getTimezone());

            if ($now->gte($at) && $now->lt($at->copy()->addMinutes(self::CATCH_UP_MINUTES))) {
                return $day->toDateString();
            }
        }

        return null;
    }

    /**
     * When the next nightly day-end run starts, or null when it is switched off.
     */
    public static function nextDayEnd(): ?Carbon
    {
        if (! self::dayEndEnabled()) {
            return null;
        }

        $last = AppSetting::valueOf('day_end.last_scheduled_for');
        $at = Carbon::parse(today()->toDateString().' '.self::dayEndTime());

        return ($last === today()->toDateString() || $at->lt(now()->subMinutes(self::CATCH_UP_MINUTES))) ? $at->addDay() : $at;
    }

    private function claimDayEnd(string $slot): bool
    {
        DB::table('app_settings')->insertOrIgnore(['key' => 'day_end.last_scheduled_for', 'value' => null, 'created_at' => now(), 'updated_at' => now()]);

        $claimed = DB::table('app_settings')
            ->where('key', 'day_end.last_scheduled_for')
            ->where(fn ($query) => $query->whereNull('value')->orWhere('value', '<', $slot))
            ->update(['value' => $slot, 'updated_at' => now()]) === 1;

        Cache::forget(AppSetting::CACHE_KEY);

        return $claimed;
    }

    private function claimTask(ScheduledTask $task, string $slot): bool
    {
        return ScheduledTask::query()->whereKey($task->id)
            ->where(fn ($query) => $query->whereNull('last_scheduled_for')->orWhere('last_scheduled_for', '<', $slot))
            ->update(['last_scheduled_for' => $slot]) === 1;
    }

    private function trimOutput(string $output): string
    {
        $output = trim($output);

        if (mb_strlen($output) <= self::OUTPUT_LIMIT) {
            return $output;
        }

        $half = intdiv(self::OUTPUT_LIMIT, 2);

        return mb_substr($output, 0, $half)."\n\n… (output shortened) …\n\n".mb_substr($output, -$half);
    }
}
