<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const TYPES = ['credit_sale', 'recovery', 'recovery_cash', 'recovery_cheque', 'bank_transfer', 'opening_balance', 'adjustment', 'return_credit', 'cheque_bounce'];

    /**
     * A shop balance moved between salesmen gets its own entry type, so it is never counted as a credit sale
     * or a recovery, and the transfer keeps the sale dates of the debt it moved, for credit aging.
     */
    public function up(): void
    {
        $this->setTypes([...self::TYPES, 'balance_transfer']);

        Schema::table('customer_balance_transfers', function (Blueprint $table) {
            $table->json('aging_parts')->nullable()->after('reason')->comment('Sale dates and amounts of the unpaid debt moved, oldest first');
        });

        DB::table('customer_employee_account_transactions')
            ->whereIn('id', DB::table('customer_balance_transfers')->select('out_transaction_id')->whereNotNull('out_transaction_id'))
            ->orWhereIn('id', DB::table('customer_balance_transfers')->select('in_transaction_id')->whereNotNull('in_transaction_id'))
            ->update(['transaction_type' => 'balance_transfer']);
    }

    public function down(): void
    {
        DB::table('customer_employee_account_transactions')->where('transaction_type', 'balance_transfer')->update(['transaction_type' => 'adjustment']);

        Schema::table('customer_balance_transfers', function (Blueprint $table) {
            $table->dropColumn('aging_parts');
        });

        $this->setTypes(self::TYPES);
    }

    /**
     * @param  array<int, string>  $types
     */
    private function setTypes(array $types): void
    {
        $list = "'".implode("','", $types)."'";

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE customer_employee_account_transactions DROP CONSTRAINT IF EXISTS customer_employee_account_transactions_transaction_type_check');
            DB::statement("ALTER TABLE customer_employee_account_transactions ADD CONSTRAINT customer_employee_account_transactions_transaction_type_check CHECK (transaction_type IN ({$list}))");
        } else {
            DB::statement("ALTER TABLE customer_employee_account_transactions MODIFY COLUMN transaction_type ENUM({$list}) NOT NULL COMMENT 'Type of transaction'");
        }
    }
};
