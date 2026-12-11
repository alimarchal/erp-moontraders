<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * "Invoice totals" GRN entry (Unilever): each line is entered as the invoice prints it (units, net value,
     * sales tax), and the invoice-level FMR, withholding tax and other charges are entered once on the GRN and
     * split across the lines. The supplier keeps its invoice types (UPL, UPFL) with each type's FMR rate.
     */
    public function up(): void
    {
        $this->allowEntryModes(['pieces', 'carton', 'invoice_totals']);

        Schema::table('suppliers', function (Blueprint $table) {
            $table->json('grn_invoice_types')->nullable()->after('grn_line_columns');
        });

        Schema::table('goods_receipt_notes', function (Blueprint $table) {
            $table->string('invoice_type', 20)->nullable()->after('supplier_invoice_date');
            $table->decimal('invoice_amount', 15, 2)->nullable()->after('invoice_type');
            $table->decimal('fmr_rate', 6, 3)->nullable()->after('invoice_amount');
            $table->decimal('fmr_amount', 15, 2)->nullable()->after('fmr_rate');
            $table->decimal('invoice_withholding_tax', 15, 2)->nullable()->after('fmr_amount');
            $table->decimal('invoice_other_charges', 15, 2)->nullable()->after('invoice_withholding_tax');
            $table->decimal('invoice_net_payable', 15, 2)->nullable()->after('invoice_other_charges');
        });

        DB::table('suppliers')
            ->where('supplier_name', 'Unilever Pakistan')
            ->update([
                'qty_entry_mode' => 'invoice_totals',
                'is_fmr_allowed' => true,
                'grn_invoice_types' => json_encode([
                    ['code' => 'UPL', 'fmr_rate' => 0.8],
                    ['code' => 'UPFL', 'fmr_rate' => 0.48],
                ]),
            ]);
    }

    public function down(): void
    {
        DB::table('suppliers')->where('qty_entry_mode', 'invoice_totals')->update(['qty_entry_mode' => 'pieces']);

        Schema::table('goods_receipt_notes', function (Blueprint $table) {
            $table->dropColumn([
                'invoice_type',
                'invoice_amount',
                'fmr_rate',
                'fmr_amount',
                'invoice_withholding_tax',
                'invoice_other_charges',
                'invoice_net_payable',
            ]);
        });

        Schema::table('suppliers', function (Blueprint $table) {
            $table->dropColumn('grn_invoice_types');
        });

        $this->allowEntryModes(['pieces', 'carton']);
    }

    /**
     * @param  list<string>  $modes
     */
    private function allowEntryModes(array $modes): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE suppliers DROP CONSTRAINT IF EXISTS suppliers_qty_entry_mode_check');
            DB::statement("ALTER TABLE suppliers ADD CONSTRAINT suppliers_qty_entry_mode_check CHECK (qty_entry_mode IN ('".implode("','", $modes)."'))");

            return;
        }

        Schema::table('suppliers', function (Blueprint $table) use ($modes) {
            $table->enum('qty_entry_mode', $modes)->default('pieces')->change();
        });
    }
};
