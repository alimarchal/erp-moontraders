<?php

namespace App\Console\Commands\DayEnd;

use App\Services\DayEnd\DayEndRunner;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('day-end:tick')]
#[Description('Run by the scheduler every minute: starts the day-end run and the own-time jobs of Settings → Day-end run when their time comes, and records that the scheduler is alive.')]
class DayEndTick extends Command
{
    public function handle(DayEndRunner $runner): int
    {
        $started = $runner->tick();

        if ($started['day_end']) {
            $this->info('Day-end run done.');
        }

        foreach ($started['tasks'] as $key) {
            $this->info("Ran {$key}.");
        }

        return self::SUCCESS;
    }
}
