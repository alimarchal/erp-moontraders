<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The month-end bottle security owed to a supplier (document type BS). Like an invoice it
 * lowers the ledger balance, but it posts Dr Empty Bottle Security Payable / Cr Creditors.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('supplier_ledger_registers', function (Blueprint $table) {
            $table->decimal('bottle_security_amount', 15, 2)->default(0)->after('claim_adjust_amount');
        });
    }

    public function down(): void
    {
        Schema::table('supplier_ledger_registers', function (Blueprint $table) {
            $table->dropColumn('bottle_security_amount');
        });
    }
};
