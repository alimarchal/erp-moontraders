<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Undoes the two English Biscuit (EBM) route changes of 12 Dec 2026, latest first, at the owner's request:
 *
 * 1. 2026_12_12_110721: ten shops back from Adeel Awan (EMP0106) to Shayan Shah (EMP0105).
 * 2. 2026_12_12_105225: the listed shops back from Aqib (EMP0121) to Adeel Awan (EMP0106).
 *
 * Only an account that move handed over is given back: it must carry that move's note and still sit with the
 * salesman it was moved to. Each goes back as it is, with its balance and any entries made since; no entries are
 * posted and the GL is unchanged (all salesmen's customers sit in the one Debtors account). A shop whose former
 * salesman has an account for it again is left alone and logged. Running it again changes nothing.
 */
return new class extends Migration
{
    /**
     * @var list<array{label: string, moved_note: string, from: array{id: int, code: string}, to: array{id: int, code: string}, customer_ids: list<int>}>
     */
    public const REVERSALS = [
        [
            'label' => 'Adeel Awan (EMP0106) back to Shayan Shah (EMP0105)',
            'moved_note' => 'Moved from Shayan Shah (EMP0105) to Adeel Awan (EMP0106)',
            'from' => ['id' => 106, 'code' => 'EMP0106'],
            'to' => ['id' => 105, 'code' => 'EMP0105'],
            'customer_ids' => [26, 184, 1206, 1061, 607, 747, 786, 1299, 1191, 900],
        ],
        [
            'label' => 'Aqib (EMP0121) back to Adeel Awan (EMP0106)',
            'moved_note' => 'Moved from Adeel Awan (EMP0106) to Aqib (EMP0121)',
            'from' => ['id' => 121, 'code' => 'EMP0121'],
            'to' => ['id' => 106, 'code' => 'EMP0106'],
            'customer_ids' => [
                1041, 12, 1212, 40, 1213, 341, 94, 157, 106, 127, 1214, 162, 168, 179, 1145, 1215, 72, 210, 1216, 218,
                236, 1217, 255, 995, 1017, 302, 304, 3, 334, 343, 1218, 1219, 1026, 435, 1220, 477, 1120, 505, 1221, 556,
                602, 1222, 673, 680, 701, 1223, 726, 756, 780, 1224, 841, 851, 1225, 1226, 707, 897, 1241, 1227, 1228,
            ],
        ],
    ];

    public function up(): void
    {
        foreach (self::REVERSALS as $reversal) {
            $this->reverse($reversal);
        }
    }

    /**
     * @param  array{label: string, moved_note: string, from: array{id: int, code: string}, to: array{id: int, code: string}, customer_ids: list<int>}  $reversal
     */
    private function reverse(array $reversal): void
    {
        $employeesMatch = collect([$reversal['from'], $reversal['to']])->every(
            fn (array $employee): bool => DB::table('employees')->where('id', $employee['id'])->where('employee_code', $employee['code'])->exists()
        );

        if (! $employeesMatch) {
            Log::warning("EBM customer move not reversed ({$reversal['label']}): employee ids do not match their codes", [
                'from' => $reversal['from'], 'to' => $reversal['to'],
            ]);

            return;
        }

        DB::transaction(function () use ($reversal) {
            // Counted with deleted accounts too: one customer may have only one account per salesman.
            $alreadyWithFormer = DB::table('customer_employee_accounts')
                ->where('employee_id', $reversal['to']['id'])
                ->whereIn('customer_id', $reversal['customer_ids'])
                ->pluck('customer_id');

            $accounts = DB::table('customer_employee_accounts')
                ->where('employee_id', $reversal['from']['id'])
                ->whereNull('deleted_at')
                ->whereIn('customer_id', $reversal['customer_ids'])
                ->where('notes', 'like', '%'.$reversal['moved_note'].'%')
                ->whereNotIn('customer_id', $alreadyWithFormer)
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

            $note = "Moved back: {$reversal['label']} on ".now()->toDateString();

            foreach ($accounts as $account) {
                DB::table('customer_employee_accounts')->where('id', $account->id)->update([
                    'employee_id' => $reversal['to']['id'],
                    'notes' => $account->notes."\n".$note,
                    'updated_at' => now(),
                ]);
            }

            Log::info("EBM customer accounts moved back: {$reversal['label']}", [
                'accounts' => $accounts->count(),
                'balance' => round($balance, 2),
                'customer_ids' => $accounts->pluck('customer_id')->all(),
                'skipped_former_has_account' => $alreadyWithFormer->all(),
            ]);
        });
    }

    public function down(): void
    {
        //
    }
};
