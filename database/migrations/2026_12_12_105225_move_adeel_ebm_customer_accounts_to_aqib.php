<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * English Biscuit (EBM) route change: the shops on the list below go from salesman Adeel Awan (EMP0106) to Aqib
 * (EMP0121). Each shop's Adeel account is handed to Aqib as it is, with its balance and history; no entries are
 * posted and the GL is unchanged (both salesmen's customers sit in the one Debtors account).
 *
 * The customer ids were matched to the list by customer code and confirmed by the owner. Five list shops have
 * no Adeel account and are not here: 211 Banday Di Hatti, 642 New City Bakers, 360 Haseeb, 1240 Khawaja GS,
 * 793 Shaheer. Only accounts still on Adeel are moved, so running it again changes nothing.
 */
return new class extends Migration
{
    public const FROM_EMPLOYEE = ['id' => 106, 'code' => 'EMP0106'];

    public const TO_EMPLOYEE = ['id' => 121, 'code' => 'EMP0121'];

    /** @var array<int, int> */
    public const CUSTOMER_IDS = [
        1041, 12, 1212, 40, 1213, 341, 94, 157, 106, 127, 1214, 162, 168, 179, 1145, 1215, 72, 210, 1216, 218,
        236, 1217, 255, 995, 1017, 302, 304, 3, 334, 343, 1218, 1219, 1026, 435, 1220, 477, 1120, 505, 1221, 556,
        602, 1222, 673, 680, 701, 1223, 726, 756, 780, 1224, 841, 851, 1225, 1226, 707, 897, 1241, 1227, 1228,
    ];

    public function up(): void
    {
        $from = DB::table('employees')->where('id', self::FROM_EMPLOYEE['id'])->where('employee_code', self::FROM_EMPLOYEE['code'])->exists();
        $to = DB::table('employees')->where('id', self::TO_EMPLOYEE['id'])->where('employee_code', self::TO_EMPLOYEE['code'])->exists();

        if (! $from || ! $to) {
            Log::warning('Adeel to Aqib customer move skipped: employee ids do not match their codes', [
                'from' => self::FROM_EMPLOYEE, 'to' => self::TO_EMPLOYEE,
            ]);

            return;
        }

        DB::transaction(function () {
            $alreadyWithAqib = DB::table('customer_employee_accounts')
                ->where('employee_id', self::TO_EMPLOYEE['id'])
                ->whereIn('customer_id', self::CUSTOMER_IDS)
                ->pluck('customer_id');

            $accounts = DB::table('customer_employee_accounts')
                ->where('employee_id', self::FROM_EMPLOYEE['id'])
                ->whereNull('deleted_at')
                ->whereIn('customer_id', self::CUSTOMER_IDS)
                ->whereNotIn('customer_id', $alreadyWithAqib)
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

            $note = 'Moved from Adeel Awan (EMP0106) to Aqib (EMP0121) on '.now()->toDateString();

            foreach ($accounts as $account) {
                DB::table('customer_employee_accounts')->where('id', $account->id)->update([
                    'employee_id' => self::TO_EMPLOYEE['id'],
                    'notes' => filled($account->notes) ? $account->notes."\n".$note : $note,
                    'updated_at' => now(),
                ]);
            }

            Log::info('EBM customer accounts moved from Adeel Awan (EMP0106) to Aqib (EMP0121)', [
                'accounts' => $accounts->count(),
                'balance' => round($balance, 2),
                'customer_ids' => $accounts->pluck('customer_id')->all(),
                'skipped_already_with_aqib' => $alreadyWithAqib->all(),
            ]);
        });
    }

    public function down(): void
    {
        //
    }
};
