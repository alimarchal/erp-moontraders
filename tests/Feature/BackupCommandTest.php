<?php

use App\Models\ScheduledTask;
use App\Services\DayEnd\DayEndRunner;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Storage::fake('backup');
    Storage::fake('google');
});

it('runs the database-only backup command successfully', function () {
    $this->artisan('backup:run --only-db')
        ->assertSuccessful();
})->skip('Skipped: mysqldump not available in CI environment');

it('stores the backup zip on the backup disk', function () {
    $this->artisan('backup:run --only-db');

    $appName = config('backup.backup.name');
    $files = Storage::disk('backup')->allFiles($appName);

    expect($files)->not->toBeEmpty()
        ->and(collect($files)->first())->toEndWith('.zip');
})->skip('Skipped: mysqldump not available in CI environment');

it('stores the backup zip on the google disk', function () {
    $this->artisan('backup:run --only-db');

    $appName = config('backup.backup.name');
    $files = Storage::disk('google')->allFiles($appName);

    expect($files)->not->toBeEmpty()
        ->and(collect($files)->first())->toEndWith('.zip');
})->skip('Skipped: mysqldump not available in CI environment');

it('runs backup:run --only-db as the first step of the 23:40 day-end run', function () {
    $first = ScheduledTask::query()->dayEnd()->first();

    expect($first->catalog_key)->toBe('backup')
        ->and($first->commandLine())->toBe('backup:run --only-db')
        ->and(DayEndRunner::dayEndTime())->toBe('23:40');
});
