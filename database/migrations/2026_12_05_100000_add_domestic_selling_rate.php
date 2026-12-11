<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * One product, two selling rates.
 *
 * Nestle 19L water is bought once on the GRN but sold at two rates: the batch selling
 * price (Commercial) and a second Domestic rate kept on the product. The split is only
 * known after the van comes back, so the settlement records how many of the sold bottles
 * went at the Domestic rate instead of moving stock between two SKUs.
 *
 * The supplier switch turns the Domestic column on in its settlements; the product holds
 * the current Domestic rate; each settlement batch line keeps a snapshot of the rate it
 * used, so changing the product later never changes a saved settlement.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('suppliers', function (Blueprint $table) {
            $table->boolean('has_domestic_rate')->default(false)->after('bottle_security_rate');
        });

        Schema::table('products', function (Blueprint $table) {
            $table->decimal('domestic_selling_price', 15, 2)->nullable()->after('unit_sell_price');
        });

        Schema::table('sales_settlement_items', function (Blueprint $table) {
            $table->decimal('quantity_sold_domestic', 15, 3)->default(0)->after('quantity_sold');
        });

        Schema::table('sales_settlement_item_batches', function (Blueprint $table) {
            $table->decimal('quantity_sold_domestic', 15, 3)->default(0)->after('quantity_sold');
            $table->decimal('domestic_selling_price', 15, 2)->nullable()->after('selling_price');
        });

        $this->moveNestleDomesticRateOntoMarketProduct();
    }

    public function down(): void
    {
        Schema::table('sales_settlement_item_batches', function (Blueprint $table) {
            $table->dropColumn(['quantity_sold_domestic', 'domestic_selling_price']);
        });

        Schema::table('sales_settlement_items', function (Blueprint $table) {
            $table->dropColumn('quantity_sold_domestic');
        });

        Schema::table('products', function (Blueprint $table) {
            $table->dropColumn('domestic_selling_price');
        });

        Schema::table('suppliers', function (Blueprint $table) {
            $table->dropColumn('has_domestic_rate');
        });
    }

    /**
     * Nestle 19L had two SKUs for the same bottle: "(Market)" and "(Domestic)". The Market
     * SKU keeps the stock and takes the Domestic SKU's price as its Domestic rate; the
     * Domestic SKU is switched off, but only while it has no stock or history of its own.
     */
    private function moveNestleDomesticRateOntoMarketProduct(): void
    {
        $supplierId = DB::table('suppliers')->where('short_name', 'NPH19L')->value('id');

        if (! $supplierId) {
            return;
        }

        DB::table('suppliers')->where('id', $supplierId)->update(['has_domestic_rate' => true]);

        $market = DB::table('products')->where('supplier_id', $supplierId)->where('product_name', 'like', '%18.9L(Market)%')->first();
        $domestic = DB::table('products')->where('supplier_id', $supplierId)->where('product_name', 'like', '%18.9L(Domestic)%')->first();

        if (! $market || ! $domestic) {
            return;
        }

        DB::table('products')->where('id', $market->id)->update(['domestic_selling_price' => $domestic->unit_sell_price]);

        $domesticHasHistory = DB::table('stock_batches')->where('product_id', $domestic->id)->exists()
            || DB::table('goods_issue_items')->where('product_id', $domestic->id)->exists()
            || DB::table('sales_settlement_items')->where('product_id', $domestic->id)->exists()
            || DB::table('goods_receipt_note_items')->where('product_id', $domestic->id)->exists();

        if (! $domesticHasHistory) {
            DB::table('products')->where('id', $domestic->id)->update(['is_active' => false]);
        }
    }
};
