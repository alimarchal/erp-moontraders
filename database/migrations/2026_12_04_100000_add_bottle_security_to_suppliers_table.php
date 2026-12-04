<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Some suppliers (Nestle 19L water) charge customers a refundable security for each empty
 * bottle. That cash arrives in the daily settlement but belongs to the supplier, so the flag
 * turns on the settlement's "Empty Bottle Security" card and the rate prefills it.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('suppliers', function (Blueprint $table) {
            $table->boolean('has_bottle_security')->default(false)->after('is_advance_tax_income');
            $table->decimal('bottle_security_rate', 15, 2)->default(0)->after('has_bottle_security');
        });

        // Nestle Pakistan-HOD 19L is the only supplier that takes a bottle security today.
        DB::table('suppliers')
            ->where('short_name', 'NPH19L')
            ->update(['has_bottle_security' => true, 'bottle_security_rate' => 1200]);
    }

    public function down(): void
    {
        Schema::table('suppliers', function (Blueprint $table) {
            $table->dropColumn(['has_bottle_security', 'bottle_security_rate']);
        });
    }
};
