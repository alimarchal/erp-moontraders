<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Empty Bottle Security Payable (2160) holds the bottle security that salesmen collect for the
 * supplier, from the settlement that brings it in until the month-end supplier ledger entry
 * (document type BS) moves it to Creditors.
 *
 * A fresh database gets its chart of accounts from the seeders after migrating, so this only
 * acts when the Current Liabilities group already exists; EmptyBottleSecurityAccountSeeder adds
 * 2160 on a fresh install.
 */
return new class extends Migration
{
    public function up(): void
    {
        $parent = DB::table('chart_of_accounts')->where('account_code', '2100')->first();

        if (! $parent || DB::table('chart_of_accounts')->where('account_code', '2160')->exists()) {
            return;
        }

        DB::table('chart_of_accounts')->insert([
            'parent_id' => $parent->id,
            'account_type_id' => $parent->account_type_id,
            'currency_id' => $parent->currency_id,
            'account_code' => '2160',
            'account_name' => 'Empty Bottle Security Payable',
            'normal_balance' => 'credit',
            'description' => 'Empty bottle security collected from customers, owed to the supplier until the month-end ledger entry',
            'is_group' => false,
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        $accountId = DB::table('chart_of_accounts')->where('account_code', '2160')->value('id');

        if ($accountId && ! DB::table('journal_entry_details')->where('chart_of_account_id', $accountId)->exists()) {
            DB::table('chart_of_accounts')->where('id', $accountId)->delete();
        }
    }
};
