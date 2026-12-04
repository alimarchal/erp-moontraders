<?php

namespace Database\Seeders;

use App\Models\ChartOfAccount;
use App\Services\LedgerRegisterService;
use Illuminate\Database\Seeder;

/**
 * 2160 Empty Bottle Security Payable under 2100 Current Liabilities. On an existing database the migration
 * adds it; a fresh database migrates before its chart of accounts is seeded, so the seeders add it here.
 */
class EmptyBottleSecurityAccountSeeder extends Seeder
{
    public function run(): void
    {
        $parent = ChartOfAccount::where('account_code', '2100')->first();

        if (! $parent) {
            $this->command?->warn('Current Liabilities (2100) not found; run ChartOfAccountSeeder first.');

            return;
        }

        ChartOfAccount::firstOrCreate(['account_code' => LedgerRegisterService::BOTTLE_SECURITY_PAYABLE_CODE], [
            'parent_id' => $parent->id,
            'account_type_id' => $parent->account_type_id,
            'currency_id' => $parent->currency_id,
            'account_name' => 'Empty Bottle Security Payable',
            'normal_balance' => 'credit',
            'description' => 'Empty bottle security collected from customers, owed to the supplier until the month-end ledger entry',
            'is_group' => false,
            'is_active' => true,
        ]);
    }
}
