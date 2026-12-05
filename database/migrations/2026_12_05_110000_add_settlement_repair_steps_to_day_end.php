<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Adds the two settlement repairs to the day-end run, after the backup and before the stock jobs, so the
 * distributor cash register keeps agreeing with Cash (1121) when a settlement is reverted or its date is
 * corrected after posting. Both change nothing on a night with nothing to move, and both can be switched off,
 * not deleted, on Settings → Day-end run.
 */
return new class extends Migration
{
    /** @var array<string, int> */
    private const STEPS = ['redate-reversals' => 24, 'align-settlement-journals' => 26];

    public function up(): void
    {
        $now = now();

        foreach (self::STEPS as $key => $sortOrder) {
            if (DB::table('scheduled_tasks')->where('catalog_key', $key)->where('mode', 'day_end')->exists()) {
                continue;
            }

            DB::table('scheduled_tasks')->insert([
                'catalog_key' => $key,
                'mode' => 'day_end',
                'options' => json_encode([]),
                'is_enabled' => true,
                'is_system' => true,
                'sort_order' => $sortOrder,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }
    }

    public function down(): void
    {
        DB::table('scheduled_tasks')->whereIn('catalog_key', array_keys(self::STEPS))->where('mode', 'day_end')->delete();
    }
};
