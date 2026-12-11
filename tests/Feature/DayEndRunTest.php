<?php

use App\Console\Commands\DayEnd\DayEndRun as DayEndRunCommand;
use App\Jobs\RunDayEndJobs;
use App\Livewire\Settings\DayEndAccessManager;
use App\Livewire\Settings\DayEndRun;
use App\Models\AppSetting;
use App\Models\ScheduledTask;
use App\Models\ScheduledTaskRun;
use App\Models\Supplier;
use App\Models\User;
use App\Services\DayEnd\DayEndRunner;
use App\Support\DayEnd\DayEndAccess;
use App\Support\DayEnd\TaskCatalog;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\BufferedOutput;

/**
 * Every command the runner starts is recorded here instead of run, so the tests do not dump the
 * database or rebuild stock.
 *
 * @param  array<string, int>  $exitCodes  Exit code per command; 0 when not listed.
 */
function fakeDayEndCommands(array $exitCodes = []): ArrayObject
{
    $calls = new ArrayObject;

    Artisan::shouldReceive('call')->andReturnUsing(function (string $command, array $parameters, $output) use ($calls, $exitCodes) {
        $calls[] = [$command, $parameters];
        $output->write("ran {$command}");

        return $exitCodes[$command] ?? 0;
    });

    return $calls;
}

beforeEach(function () {
    // The migration marks tonight as already started when it runs between 23:40 and 01:00, so the suite would
    // depend on the hour it runs at. Every test starts from a day-end run that has never started.
    DB::table('app_settings')->where('key', 'day_end.last_scheduled_for')->update(['value' => null]);
    Cache::forget(AppSetting::CACHE_KEY);
});

function dayEndSuperAdmin(): User
{
    Role::findOrCreate('super-admin');

    return tap(User::factory()->create())->assignRole('super-admin');
}

function dayEndCompanyUser(Supplier $supplier, array $permissions = ['day-end-view', 'day-end-run', 'day-end-manage', 'day-end-add-step']): User
{
    return tap(User::factory()->create(['supplier_id' => $supplier->id]))->givePermissionTo($permissions);
}

it('carries the old nightly schedule over as one ordered day-end run and two own-time jobs', function () {
    expect(ScheduledTask::query()->dayEnd()->pluck('catalog_key')->all())->toBe([
        'backup', 'backup-clean', 'redate-reversals', 'align-settlement-journals', 'inventory-snapshot', 'snapshot-rebuild',
        'verify-consistency', 'verify-costs', 'reconcile-stock-gl',
    ])
        ->and(ScheduledTask::where('catalog_key', 'snapshot-rebuild')->first()->commandLine())
        ->toBe('inventory:snapshots:rebuild --days=90 --with-vans --include-backdated=3')
        ->and(ScheduledTask::query()->ownTime()->pluck('run_time', 'catalog_key')->all())
        ->toBe(['prune-attachment-staging' => '03:10', 'notify-pending' => '07:00'])
        ->and(DayEndRunner::dayEndTime())->toBe('23:40');
});

it('leaves only the every-minute tick and the history prune in the Laravel schedule', function () {
    $commands = collect(app(Schedule::class)->events())->map(fn ($event) => [$event->command, $event->expression]);

    expect($commands->filter(fn ($row) => str_contains($row[0], 'day-end:tick'))->first()[1])->toBe('* * * * *')
        ->and($commands->contains(fn ($row) => str_contains($row[0], 'backup:run')))->toBeFalse()
        ->and($commands->contains(fn ($row) => str_contains($row[0], 'model:prune')))->toBeTrue();
});

it('starts the day-end run once at its time and runs the steps in order', function () {
    $calls = fakeDayEndCommands();
    $runner = app(DayEndRunner::class);

    expect($runner->tick(Carbon::parse('2026-12-04 23:39'))['day_end'])->toBeFalse();
    expect($runner->tick(Carbon::parse('2026-12-04 23:40'))['day_end'])->toBeTrue();
    expect($runner->tick(Carbon::parse('2026-12-04 23:41'))['day_end'])->toBeFalse();

    expect(array_column($calls->getArrayCopy(), 0))->toBe([
        'backup:run', 'backup:clean', 'sales-settlement:redate-reversals', 'sales-settlement:align-journal-date',
        'inventory:snapshot', 'inventory:snapshots:rebuild',
        'inventory:verify-consistency', 'inventory:verify-costs', 'accounting:reconcile-stock-gl',
    ])
        ->and(ScheduledTaskRun::where('trigger', 'schedule')->where('status', 'succeeded')->count())->toBe(9)
        ->and(ScheduledTaskRun::distinct()->count('batch'))->toBe(1)
        ->and(ScheduledTaskRun::where('catalog_key', 'snapshot-rebuild')->value('output'))->toBe('ran inventory:snapshots:rebuild');
});

it('makes up a day-end start missed by under an hour, even past midnight, but not one missed longer', function () {
    fakeDayEndCommands();
    $runner = app(DayEndRunner::class);

    expect($runner->tick(Carbon::parse('2026-12-05 00:20'))['day_end'])->toBeTrue()
        ->and(AppSetting::valueOf('day_end.last_scheduled_for'))->toBe('2026-12-04')
        ->and($runner->tick(Carbon::parse('2026-12-06 00:45'))['day_end'])->toBeFalse();
});

it('starts nothing at night when the day-end run is switched off', function () {
    $calls = fakeDayEndCommands();
    AppSetting::put('day_end.enabled', '0');

    app(DayEndRunner::class)->tick(Carbon::parse('2026-12-04 23:40'));

    expect($calls)->toHaveCount(0);
});

it('runs an own-time job at its own time, once a day', function () {
    $calls = fakeDayEndCommands();
    $runner = app(DayEndRunner::class);

    $runner->tick(Carbon::parse('2026-12-04 07:00'));
    $runner->tick(Carbon::parse('2026-12-04 07:05'));

    expect(array_column($calls->getArrayCopy(), 0))->toBe(['settlements:notify-pending']);
});

it('records a failed step and still runs the rest, or skips the rest when told to stop at the first failure', function (bool $stop, string $after) {
    fakeDayEndCommands(['inventory:snapshot' => 1]);
    AppSetting::put('day_end.stop_on_failure', $stop ? '1' : '0');

    app(DayEndRunner::class)->tick(Carbon::parse('2026-12-04 23:40'));

    expect(ScheduledTaskRun::where('catalog_key', 'inventory-snapshot')->value('status'))->toBe('failed')
        ->and(ScheduledTaskRun::where('catalog_key', 'inventory-snapshot')->value('exit_code'))->toBe(1)
        ->and(ScheduledTaskRun::where('catalog_key', 'reconcile-stock-gl')->value('status'))->toBe($after);
})->with([
    'carry on' => [false, 'succeeded'],
    'stop' => [true, 'skipped'],
]);

it('records an exception thrown by a job as a failure with its message', function () {
    Artisan::shouldReceive('call')->andThrow(new RuntimeException('disk full'));
    $task = ScheduledTask::where('catalog_key', 'verify-costs')->first();
    $runner = app(DayEndRunner::class);

    $run = $runner->execute($runner->queue($task, 'manual'));

    expect($run->status)->toBe('failed')
        ->and($run->output)->toContain('disk full');
});

it('does not start a job twice: a second start while it runs is recorded as skipped', function () {
    $calls = fakeDayEndCommands();
    $task = ScheduledTask::where('catalog_key', 'snapshot-rebuild')->first();
    $runner = app(DayEndRunner::class);
    $lock = Cache::lock('day-end-task:snapshot-rebuild', 60);
    $lock->get();

    $run = $runner->execute($runner->queue($task, 'manual'));
    $lock->release();

    expect($run->status)->toBe('skipped')
        ->and($calls)->toHaveCount(0);
});

it('closes a run whose process died long ago as failed', function () {
    $run = ScheduledTaskRun::factory()->create(['status' => 'running', 'started_at' => now()->subHours(2), 'finished_at' => null, 'output' => null]);

    ScheduledTaskRun::closeAbandoned();

    expect($run->fresh()->status)->toBe('failed')
        ->and($run->fresh()->output)->toContain('Stopped without finishing');
});

it('drops any option the catalog does not list, so --post or --fix can never be passed from the page', function () {
    $clean = TaskCatalog::clean('reconcile-stock-gl', ['tolerance' => '100', 'post' => true, 'max' => 1], manual: true);

    expect($clean)->toBe(['tolerance' => 100])
        ->and(TaskCatalog::parameters('reconcile-stock-gl', $clean + ['post' => true], 5))->toBe(['--tolerance' => 100]);
});

it('shows a To date given without a From date by name in the command line, so it is not read as the From date', function () {
    $parameters = TaskCatalog::parameters('snapshot-rebuild', TaskCatalog::clean('snapshot-rebuild', ['end_date' => '2026-12-03'], manual: true), null);

    expect($parameters['end_date'])->toBe('2026-12-03')
        ->and(TaskCatalog::commandLine('snapshot-rebuild', $parameters))->toBe('inventory:snapshots:rebuild --days=90 --with-vans --include-backdated=3 end_date=2026-12-03')
        ->and(TaskCatalog::commandLine('snapshot-rebuild', TaskCatalog::parameters('snapshot-rebuild', TaskCatalog::clean('snapshot-rebuild', ['start_date' => '2026-12-01', 'end_date' => '2026-12-03'], manual: true), null)))->toEndWith(' 2026-12-01 2026-12-03');
});

it('runs one job from the terminal by its key or its id', function () {
    $calls = fakeDayEndCommands();
    $rebuild = ScheduledTask::where('catalog_key', 'snapshot-rebuild')->first();

    // Artisan itself is faked above, so the command is run directly.
    $run = fn (string $task): int => tap(app(DayEndRunCommand::class))->setLaravel(app())->run(new ArrayInput(['task' => $task]), new BufferedOutput);

    expect($run('snapshot-rebuild'))->toBe(0)
        ->and($run((string) $rebuild->id))->toBe(0)
        ->and($run('no-such-job'))->toBe(1);

    expect(ScheduledTaskRun::where('scheduled_task_id', $rebuild->id)->count())->toBe(2)
        ->and(collect($calls)->pluck(0)->all())->toBe(['inventory:snapshots:rebuild', 'inventory:snapshots:rebuild']);
});

it('does not start a company day-end run while another day-end run, of any company, is still going', function () {
    Bus::fake();
    $nestle = Supplier::factory()->create();
    ScheduledTaskRun::factory()->create(['catalog_key' => 'backup', 'batch' => (string) Str::uuid(), 'status' => ScheduledTaskRun::RUNNING, 'started_at' => now()]);
    $this->actingAs(dayEndCompanyUser($nestle, ['day-end-view', 'day-end-run-all']));

    Livewire::test(DayEndRun::class)->call('confirmDayEnd')->call('runDayEnd');

    expect(ScheduledTaskRun::count())->toBe(1);
    Bus::assertNothingDispatched();
});

it('lets a super admin open the page, but nobody without day-end-view', function () {
    $this->actingAs(dayEndSuperAdmin())->get(route('settings.day-end.index'))
        ->assertSuccessful()
        ->assertSee('Nightly day-end run')
        ->assertSee('Rebuild stock history');

    $this->get(route('settings.day-end.help'))->assertSuccessful()->assertSee('ڈے اینڈ رن');

    $this->actingAs(User::factory()->create())->get(route('settings.day-end.index'))->assertForbidden();
    $this->get(route('settings.day-end.help'))->assertForbidden();
});

it('lets a super admin change the start time and run one job now with dates for this run only', function () {
    Bus::fake();
    $this->actingAs(dayEndSuperAdmin());
    $task = ScheduledTask::where('catalog_key', 'snapshot-rebuild')->first();

    Livewire::test(DayEndRun::class)
        ->set('dayEndTime', '23:15')
        ->call('saveDayEndSettings')
        ->assertHasNoErrors()
        ->call('openRun', $task->id)
        ->set('runOptions.start_date', '2026-11-01')
        ->set('runOptions.end_date', '2026-11-30')
        ->call('runTask')
        ->assertHasNoErrors();

    $run = ScheduledTaskRun::sole();

    expect(DayEndRunner::dayEndTime())->toBe('23:15')
        ->and($run->status)->toBe('queued')
        ->and($run->trigger)->toBe('manual')
        ->and($run->command_line)->toBe('inventory:snapshots:rebuild --days=90 --with-vans --include-backdated=3 2026-11-01 2026-11-30')
        ->and($task->fresh()->effectiveOptions())->not->toHaveKey('start_date');

    Bus::assertDispatchedAfterResponse(RunDayEndJobs::class, fn (RunDayEndJobs $job) => $job->runIds === [$run->id]);
});

it('runs the queued runs of a Run now, in order', function () {
    $calls = fakeDayEndCommands();
    $runs = app(DayEndRunner::class)->queueDayEnd('manual');

    (new RunDayEndJobs($runs->pluck('id')->all()))->handle(app(DayEndRunner::class));

    expect($calls)->toHaveCount(9)
        ->and(ScheduledTaskRun::where('status', 'succeeded')->count())->toBe(9);
});

it('offers the settlement repairs as a dry run when run by hand, and runs them for real at night', function () {
    Bus::fake();
    $this->actingAs(dayEndSuperAdmin());
    $task = ScheduledTask::where('catalog_key', 'align-settlement-journals')->first();

    Livewire::test(DayEndRun::class)
        ->call('openRun', $task->id)
        ->call('runTask')
        ->assertHasNoErrors()
        ->call('openRun', $task->id)
        ->set('runOptions.dry-run', false)
        ->call('runTask')
        ->assertHasNoErrors();

    expect(ScheduledTaskRun::orderBy('id')->pluck('command_line')->all())->toBe([
        'sales-settlement:align-journal-date --dry-run',
        'sales-settlement:align-journal-date',
    ])
        ->and($task->commandLine())->toBe('sales-settlement:align-journal-date')
        ->and(ScheduledTask::where('catalog_key', 'redate-reversals')->first()->commandLine())->toBe('sales-settlement:redate-reversals');
});

it('refuses Run now to a user who may only view', function () {
    $supplier = Supplier::factory()->create();
    $this->actingAs(dayEndCompanyUser($supplier, ['day-end-view']));

    Livewire::test(DayEndRun::class)
        ->call('openRun', ScheduledTask::where('catalog_key', 'snapshot-rebuild')->value('id'))
        ->assertForbidden();
});

it('shows a company user only the jobs that can run for one company, and runs them only for that company', function () {
    Bus::fake();
    $nestle = Supplier::factory()->create();
    $other = Supplier::factory()->create();
    $this->actingAs(dayEndCompanyUser($nestle));
    $rebuild = ScheduledTask::where('catalog_key', 'snapshot-rebuild')->first();

    $component = Livewire::test(DayEndRun::class);

    expect($component->get('dayEndTasks')->pluck('catalog_key')->all())->toBe(['snapshot-rebuild', 'verify-consistency'])
        ->and($component->get('ownTimeTasks'))->toBeEmpty();

    $component->call('openRun', $rebuild->id)
        ->set('runSupplierId', (string) $other->id)
        ->call('runTask')
        ->assertHasErrors('runSupplierId')
        ->set('runSupplierId', '')
        ->call('runTask')
        ->assertHasErrors('runSupplierId')
        ->set('runSupplierId', (string) $nestle->id)
        ->call('runTask')
        ->assertHasNoErrors();

    expect(fn () => $component->call('openRun', ScheduledTask::where('catalog_key', 'backup')->value('id')))
        ->toThrow(ModelNotFoundException::class);

    expect(ScheduledTaskRun::sole()->supplier_id)->toBe($nestle->id)
        ->and(ScheduledTaskRun::sole()->command_line)->toEndWith("--supplier_id={$nestle->id}");
});

it('lets a user run for every company ticked for them, and for no other', function () {
    Bus::fake();
    $own = Supplier::factory()->create();
    $ticked = Supplier::factory()->create();
    $notTicked = Supplier::factory()->create();
    $user = dayEndCompanyUser($own, ['day-end-view', 'day-end-run-all']);
    DayEndAccess::syncSuppliers($user, [$ticked->id]);
    $this->actingAs($user);

    expect(DayEndAccess::allowedSupplierIds($user))->toBe(collect([$own->id, $ticked->id])->sort()->values()->all());

    Livewire::test(DayEndRun::class)
        ->call('confirmDayEnd')
        ->set('dayEndSupplierId', (string) $notTicked->id)
        ->call('runDayEnd')
        ->assertHasErrors('dayEndSupplierId')
        ->set('dayEndSupplierId', (string) $ticked->id)
        ->call('runDayEnd')
        ->assertHasNoErrors();

    expect(ScheduledTaskRun::pluck('catalog_key')->all())->toBe(['snapshot-rebuild', 'verify-consistency'])
        ->and(ScheduledTaskRun::pluck('supplier_id')->unique()->values()->all())->toBe([$ticked->id]);
});

it('shows a user who may only run jobs nothing but the Run now buttons', function () {
    $supplier = Supplier::factory()->create();
    $this->actingAs(dayEndCompanyUser($supplier, ['day-end-view', 'day-end-run']));

    Livewire::test(DayEndRun::class)
        ->assertSee('Run now')
        ->assertDontSee('Switch off')
        ->assertDontSee('+ Add a step')
        ->assertDontSee('Run for my company now')
        ->assertDontSee('Give access')
        ->call('editTask', ScheduledTask::where('catalog_key', 'snapshot-rebuild')->value('id'))
        ->assertForbidden();
});

it('gives the whole-system jobs only to a user with all companies', function () {
    $this->actingAs(dayEndCompanyUser(Supplier::factory()->create(), ['day-end-view', 'day-end-run', 'day-end-all-companies']));

    expect(Livewire::test(DayEndRun::class)->get('dayEndTasks'))->toHaveCount(9);
});

it('lets a company user add a step for their own company but not change a shared one or the nightly time', function () {
    $nestle = Supplier::factory()->create();
    $other = Supplier::factory()->create();
    $this->actingAs(dayEndCompanyUser($nestle));

    Livewire::test(DayEndRun::class)
        ->call('newTask', 'day_end')
        ->set('form.catalog_key', 'snapshot-rebuild')
        ->set('form.supplier_id', (string) $other->id)
        ->set('form.options.days', 200)
        ->call('saveTask')
        ->assertHasErrors('form.supplier_id')
        ->set('form.supplier_id', (string) $nestle->id)
        ->call('saveTask')
        ->assertHasNoErrors();

    $added = ScheduledTask::where('is_system', false)->sole();

    expect($added->supplier_id)->toBe($nestle->id)
        ->and($added->commandLine())->toBe("inventory:snapshots:rebuild --days=200 --with-vans --include-backdated=3 --supplier_id={$nestle->id}");

    Livewire::test(DayEndRun::class)->call('editTask', ScheduledTask::where('catalog_key', 'snapshot-rebuild')->where('is_system', true)->value('id'))->assertForbidden();
    Livewire::test(DayEndRun::class)->set('dayEndTime', '20:00')->call('saveDayEndSettings')->assertForbidden();
    Livewire::test(DayEndRun::class)->call('deleteTask', $added->id)->assertForbidden();

    expect(DayEndRunner::dayEndTime())->toBe('23:40');
});

it('lets a super admin give a user buttons and companies, and take them away', function () {
    $user = User::factory()->create(['is_active' => 'Yes']);
    $nestle = Supplier::factory()->create();
    $this->actingAs(dayEndSuperAdmin());

    Livewire::test(DayEndAccessManager::class)
        ->call('open')
        ->set('userId', (string) $user->id)
        ->set('permissions', ['day-end-run'])
        ->set('supplierIds', [(string) $nestle->id])
        ->call('save')
        ->assertHasNoErrors();

    $user->refresh();
    expect($user->getDirectPermissions()->pluck('name')->sort()->values()->all())->toBe(['day-end-run', 'day-end-view'])
        ->and(DayEndAccess::allowedSupplierIds($user))->toBe([$nestle->id]);

    Livewire::test(DayEndAccessManager::class)->call('remove', $user->id);

    $user = User::find($user->id);
    expect($user->getDirectPermissions())->toBeEmpty()
        ->and(DayEndAccess::allowedSupplierIds($user))->toBe([]);
});

it('keeps the Access section to super admins', function () {
    $this->actingAs(dayEndCompanyUser(Supplier::factory()->create(), array_keys(DayEndAccess::PERMISSIONS)));

    Livewire::test(DayEndAccessManager::class)->assertForbidden();
    Livewire::test(DayEndRun::class)->assertDontSee('Give access');
});

it('rolls back everything a writing job changed when it breaks half-way', function () {
    Artisan::shouldReceive('call')->andReturnUsing(function () {
        AppSetting::put('half-way', 'written');

        throw new RuntimeException('connection lost');
    });
    $task = ScheduledTask::where('catalog_key', 'inventory-snapshot')->first();
    $runner = app(DayEndRunner::class);

    $run = $runner->execute($runner->queue($task, 'manual'));

    expect($run->status)->toBe('failed')
        ->and($run->output)->toContain('rolled back')
        ->and(AppSetting::where('key', 'half-way')->exists())->toBeFalse();
});

it('lets a company user see only their own company runs in the history', function () {
    $nestle = Supplier::factory()->create();
    $rebuild = ScheduledTask::where('catalog_key', 'snapshot-rebuild')->first();
    $own = ScheduledTaskRun::factory()->create(['scheduled_task_id' => $rebuild->id, 'catalog_key' => 'snapshot-rebuild', 'supplier_id' => $nestle->id, 'trigger' => 'manual']);
    ScheduledTaskRun::factory()->failed()->create(['scheduled_task_id' => $rebuild->id, 'catalog_key' => 'snapshot-rebuild', 'supplier_id' => Supplier::factory()->create()->id]);
    ScheduledTaskRun::factory()->failed()->create(['catalog_key' => 'backup', 'command_line' => 'backup:run --only-db']);
    $this->actingAs(dayEndCompanyUser($nestle));

    $component = Livewire::test(DayEndRun::class);

    expect($component->viewData('runs')->pluck('id')->all())->toBe([$own->id])
        ->and($component->instance()->latestRuns->get($rebuild->id)->id)->toBe($own->id);
});

it('keeps a job carried over from the old schedule: it can be switched off, not deleted', function () {
    $this->actingAs(dayEndSuperAdmin());
    $backup = ScheduledTask::where('catalog_key', 'backup')->first();

    Livewire::test(DayEndRun::class)->call('toggleEnabled', $backup->id);
    expect($backup->fresh()->is_enabled)->toBeFalse();

    Livewire::test(DayEndRun::class)->call('deleteTask', $backup->id)->assertForbidden();
    expect($backup->fresh())->not->toBeNull();
});

it('moves a day-end step up the order', function () {
    $this->actingAs(dayEndSuperAdmin());
    $snapshot = ScheduledTask::where('catalog_key', 'inventory-snapshot')->first();

    Livewire::test(DayEndRun::class)->call('move', $snapshot->id, 'up');

    expect(ScheduledTask::query()->dayEnd()->pluck('catalog_key')->take(5)->all())
        ->toBe(['backup', 'backup-clean', 'redate-reversals', 'inventory-snapshot', 'align-settlement-journals']);
});
