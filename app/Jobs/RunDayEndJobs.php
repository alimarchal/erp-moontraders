<?php

namespace App\Jobs;

use App\Models\ScheduledTaskRun;
use App\Services\DayEnd\DayEndRunner;
use Illuminate\Foundation\Bus\Dispatchable;

/**
 * Runs the queued runs a Run now button recorded. Dispatched after the response, so the page
 * answers at once and follows the runs as they go; no queue worker is needed.
 */
class RunDayEndJobs
{
    use Dispatchable;

    /**
     * @param  list<int>  $runIds  In the order they are to run.
     */
    public function __construct(public array $runIds, public bool $stopOnFailure = false) {}

    public function handle(DayEndRunner $runner): void
    {
        $runs = ScheduledTaskRun::query()->whereKey($this->runIds)->get()
            ->sortBy(fn (ScheduledTaskRun $run) => array_search($run->id, $this->runIds, true))
            ->values();

        $runner->executeAll($runs, $this->stopOnFailure);
    }
}
