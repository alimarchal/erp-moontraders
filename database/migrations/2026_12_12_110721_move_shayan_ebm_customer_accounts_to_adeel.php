<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * English Biscuit (EBM) route change: ten shops go from salesman Shayan Shah (EMP0105) to Adeel Awan (EMP0106).
 * Each shop's Shayan account is handed to Adeel as it is, with its whole balance and history; no entries are
 * posted and the GL is unchanged (both salesmen's customers sit in the one Debtors account).
 *
 * The customer ids were matched to the owner's list by customer code and confirmed by them. Only accounts still
 * on Shayan are moved, so running it again changes nothing.
 */
return new class extends Migration
{
    public const FROM_EMPLOYEE = ['id' => 105, 'code' => 'EMP0105'];

    public const TO_EMPLOYEE = ['id' => 106, 'code' => 'EMP0106'];

    /** @var array<int, int> */
    public const CUSTOMER_IDS = [26, 184, 1206, 1061, 607, 747, 786, 1299, 1191, 900];

    public function up(): void
    {
        $from = DB::table('employees')->where('id', self::FROM_EMPLOYEE['id'])->where('employee_code', self::FROM_EMPLOYEE['code'])->exists();
        $to = DB::table('employees')->where('id', self::TO_EMPLOYEE['id'])->where('employee_code', self::TO_EMPLOYEE['code'])->exists();

        if (! $from || ! $to) {
            Log::warning('Shayan to Adeel customer move skipped: employee ids do not match their codes', [
                'from' => self::FROM_EMPLOYEE, 'to' => self::TO_EMPLOYEE,
            ]);

            return;
        }

        DB::transaction(function () {
            $alreadyWithAdeel = DB::table('customer_employee_accounts')
                ->where('employee_id', self::TO_EMPLOYEE['id'])
                ->whereIn('customer_id', self::CUSTOMER_IDS)
                ->pluck('customer_id');

            $accounts = DB::table('customer_employee_accounts')
                ->where('employee_id', self::FROM_EMPLOYEE['id'])
                ->whereNull('deleted_at')
                ->whereIn('customer_id', self::CUSTOMER_IDS)
                ->whereNotIn('customer_id', $alreadyWithAdeel)
                ->lockForUpdate()
                ->get(['id', 'customer_id', 'notes']);

            if ($accounts->isEmpty()) {
                return;
            }

            $balance = (float) DB::table('customer_employee_account_transactions')
                ->whereIn('customer_employee_account_id', $accounts->pluck('id'))
                ->whereNull('deleted_at')
                ->selectRaw('COALESCE(SUM(debit), 0) - COALESCE(SUM(credit), 0) as balance')
                ->value('balance');

            $note = 'Moved from Shayan Shah (EMP0105) to Adeel Awan (EMP0106) on '.now()->toDateString();

            foreach ($accounts as $account) {
                DB::table('customer_employee_accounts')->where('id', $account->id)->update([
                    'employee_id' => self::TO_EMPLOYEE['id'],
                    'notes' => filled($account->notes) ? $account->notes."\n".$note : $note,
                    'updated_at' => now(),
                ]);
            }

            Log::info('EBM customer accounts moved from Shayan Shah (EMP0105) to Adeel Awan (EMP0106)', [
                'accounts' => $accounts->count(),
                'balance' => round($balance, 2),
                'customer_ids' => $accounts->pluck('customer_id')->all(),
                'skipped_already_with_adeel' => $alreadyWithAdeel->all(),
            ]);
        });
    }

    public function down(): void
    {
        //
    }
};
