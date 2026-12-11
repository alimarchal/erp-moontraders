<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\PermissionRegistrar;

/**
 * Settings → Day-end run. The nightly jobs that were written into routes/console.php become rows
 * a super admin can change, run by hand and follow, and every run is recorded.
 *
 * The rows below carry over the old schedule as it was (backup at 23:40, then the stock jobs),
 * now as one day-end run that does the steps one after another, plus backup:clean, which was
 * never scheduled. The permissions (one per button, see DayEndAccess) go to no role: super
 * admins pass every check anyway, and anyone else is given them by hand, with the companies
 * they may work for.
 */
return new class extends Migration
{
    /** @var array<int, string> */
    private const PERMISSIONS = [
        'day-end-view', 'day-end-run', 'day-end-run-all', 'day-end-manage',
        'day-end-add-step', 'day-end-delete-step', 'day-end-all-companies',
    ];

    public function up(): void
    {
        Schema::create('scheduled_tasks', function (Blueprint $table) {
            $table->id();
            $table->string('catalog_key', 60);
            $table->string('mode', 20)->default('day_end')->comment('day_end: a step of the nightly run; own_time: runs alone at run_time');
            $table->string('run_time', 5)->nullable()->comment('HH:MM, for own_time tasks');
            $table->json('options')->nullable();
            $table->foreignId('supplier_id')->nullable()->constrained('suppliers')->nullOnDelete();
            $table->boolean('is_enabled')->default(true);
            $table->boolean('is_system')->default(false)->comment('Carried over from the old schedule: can be switched off, not deleted');
            $table->unsignedInteger('sort_order')->default(0);
            $table->string('notes', 500)->nullable();
            $table->date('last_scheduled_for')->nullable()->comment('The day this own_time task was last started by the scheduler');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['mode', 'is_enabled', 'sort_order']);
        });

        Schema::create('scheduled_task_runs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('scheduled_task_id')->nullable()->constrained('scheduled_tasks')->nullOnDelete();
            $table->string('catalog_key', 60);
            $table->string('command_line', 500);
            $table->json('parameters')->nullable()->comment('Exactly what is passed to the command');
            $table->foreignId('supplier_id')->nullable()->constrained('suppliers')->nullOnDelete();
            $table->uuid('batch')->nullable()->comment('Steps of one day-end run share it');
            $table->string('trigger', 20)->comment('schedule or manual');
            $table->foreignId('triggered_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('status', 20)->default('queued');
            $table->integer('exit_code')->nullable();
            $table->longText('output')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->unsignedInteger('duration_ms')->nullable();
            $table->timestamps();

            $table->index('batch');
            $table->index(['status', 'created_at']);
            $table->index(['catalog_key', 'created_at']);
        });

        // The companies a user who is not given every company may work for on the page.
        Schema::create('day_end_user_suppliers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('supplier_id')->constrained('suppliers')->cascadeOnDelete();
            $table->timestamps();

            $table->unique(['user_id', 'supplier_id']);
        });

        $now = now();
        $steps = [
            ['backup', ['only-db' => true]],
            ['backup-clean', []],
            ['inventory-snapshot', []],
            ['snapshot-rebuild', ['days' => 90, 'with-vans' => true, 'include-backdated' => 3]],
            ['verify-consistency', []],
            ['verify-costs', []],
            ['reconcile-stock-gl', ['tolerance' => 5000]],
        ];

        foreach ($steps as $index => [$key, $options]) {
            DB::table('scheduled_tasks')->insert([
                'catalog_key' => $key,
                'mode' => 'day_end',
                'options' => json_encode($options),
                'is_enabled' => true,
                'is_system' => true,
                'sort_order' => ($index + 1) * 10,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }

        foreach ([['notify-pending', '07:00', []], ['prune-attachment-staging', '03:10', ['hours' => 24]]] as $index => [$key, $time, $options]) {
            DB::table('scheduled_tasks')->insert([
                'catalog_key' => $key,
                'mode' => 'own_time',
                'run_time' => $time,
                'options' => json_encode($options),
                'is_enabled' => true,
                'is_system' => true,
                'sort_order' => ($index + 1) * 10,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }

        // The run's own settings. Deployed between 23:40 and 01:00, that night counts as already
        // started, so the new scheduler does not run again on top of the old schedule's run.
        $alreadyRan = match (true) {
            $now->format('H:i') >= '23:40' => $now->toDateString(),
            $now->format('H:i') < '01:00' => $now->copy()->subDay()->toDateString(),
            default => null,
        };

        foreach (['day_end.time' => '23:40', 'day_end.enabled' => '1', 'day_end.stop_on_failure' => '0', 'day_end.last_scheduled_for' => $alreadyRan] as $key => $value) {
            DB::table('app_settings')->insertOrIgnore(['key' => $key, 'value' => $value, 'created_at' => $now, 'updated_at' => $now]);
        }

        DB::table('permissions')->insertOrIgnore(array_map(fn (string $name) => [
            'name' => $name,
            'guard_name' => 'web',
            'created_at' => $now,
            'updated_at' => $now,
        ], self::PERMISSIONS));

        app()[PermissionRegistrar::class]->forgetCachedPermissions();
    }

    public function down(): void
    {
        Schema::dropIfExists('day_end_user_suppliers');
        Schema::dropIfExists('scheduled_task_runs');
        Schema::dropIfExists('scheduled_tasks');

        DB::table('app_settings')->whereIn('key', ['day_end.time', 'day_end.enabled', 'day_end.stop_on_failure', 'day_end.last_scheduled_for'])->delete();

        $permissionIds = DB::table('permissions')->whereIn('name', self::PERMISSIONS)->where('guard_name', 'web')->pluck('id');
        DB::table('role_has_permissions')->whereIn('permission_id', $permissionIds)->delete();
        DB::table('model_has_permissions')->whereIn('permission_id', $permissionIds)->delete();
        DB::table('permissions')->whereIn('id', $permissionIds)->delete();

        app()[PermissionRegistrar::class]->forgetCachedPermissions();
    }
};
