<?php

namespace App\Models;

use App\Support\DayEnd\TaskCatalog;
use Database\Factories\ScheduledTaskRunFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One run of a Day-end run job, nightly or started by hand: what ran, for which company, who
 * started it, how it ended and everything it printed.
 */
class ScheduledTaskRun extends Model
{
    /** @use HasFactory<ScheduledTaskRunFactory> */
    use HasFactory, MassPrunable;

    public const QUEUED = 'queued';

    public const RUNNING = 'running';

    public const SUCCEEDED = 'succeeded';

    public const FAILED = 'failed';

    public const SKIPPED = 'skipped';

    /** Run history older than this is deleted by model:prune. */
    public const KEEP_DAYS = 180;

    protected $fillable = [
        'scheduled_task_id', 'catalog_key', 'command_line', 'parameters', 'supplier_id', 'batch', 'trigger',
        'triggered_by', 'status', 'exit_code', 'output', 'started_at', 'finished_at', 'duration_ms',
    ];

    protected function casts(): array
    {
        return [
            'parameters' => 'array',
            'started_at' => 'datetime',
            'finished_at' => 'datetime',
        ];
    }

    public function task(): BelongsTo
    {
        return $this->belongsTo(ScheduledTask::class, 'scheduled_task_id');
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    public function triggeredBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'triggered_by');
    }

    /**
     * @return Builder<ScheduledTaskRun>
     */
    public function prunable(): Builder
    {
        return static::where('created_at', '<', now()->subDays(self::KEEP_DAYS));
    }

    public function name(): string
    {
        return TaskCatalog::has($this->catalog_key) ? TaskCatalog::get($this->catalog_key)['name'] : $this->catalog_key;
    }

    public function isActive(): bool
    {
        return in_array($this->status, [self::QUEUED, self::RUNNING], true);
    }

    /**
     * A run whose process died (server restart, PHP time limit) never writes its end. Once it is
     * well past its task's time limit it is closed as failed, so the page stops showing it as
     * running and the next run is not refused.
     */
    public static function closeAbandoned(): int
    {
        $closed = 0;

        static::query()->whereIn('status', [self::QUEUED, self::RUNNING])->get()->each(function (ScheduledTaskRun $run) use (&$closed) {
            $timeout = TaskCatalog::has($run->catalog_key) ? TaskCatalog::get($run->catalog_key)['timeout'] : 60;
            $since = $run->started_at ?? $run->created_at;

            // A queued step waits for the steps before it, so it gets the whole night.
            $limit = $run->status === self::QUEUED ? 360 : $timeout + 15;

            if ($since->lt(now()->subMinutes($limit))) {
                $run->update([
                    'status' => self::FAILED,
                    'finished_at' => now(),
                    'output' => trim(($run->output ?? '')."\n\nStopped without finishing: the process ended (server restart or time limit) before this run wrote its result."),
                ]);
                $closed++;
            }
        });

        return $closed;
    }
}
