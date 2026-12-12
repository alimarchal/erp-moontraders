<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * The opening stock import rounded each line's invoice price to 2dp but kept the line total at the
 * unrounded price, so a large quantity (57,073 × 9.176 stored as 9.18) left quantity × unit_cost
 * hundreds of rupees off the total and the GRN could not be posted. The total is the figure taken from
 * the file, so draft opening stock lines are re-costed at total ÷ quantity. Posted GRNs already carry
 * stock and journals and are left alone.
 */
return new class extends Migration
{
    public function up(): void
    {
        $lines = DB::table('goods_receipt_note_items as item')
            ->join('goods_receipt_notes as grn', 'grn.id', '=', 'item.grn_id')
            ->where('grn.is_opening_stock', true)
            ->where('grn.status', 'draft')
            ->whereNull('grn.deleted_at')
            ->where('item.quantity_accepted', '>', 0)
            ->select('item.id', 'item.quantity_accepted', 'item.unit_cost', 'item.total_cost')
            ->get()
            ->filter(fn ($line) => abs((float) $line->total_cost - (float) $line->quantity_accepted * (float) $line->unit_cost) > 0.01);

        foreach ($lines as $line) {
            $unitCost = round((float) $line->total_cost / (float) $line->quantity_accepted, 6);

            DB::table('goods_receipt_note_items')->where('id', $line->id)->update([
                'unit_cost' => $unitCost,
                'unit_price_per_case' => $unitCost,
            ]);
        }

        if ($lines->isNotEmpty()) {
            Log::info('Draft opening stock lines re-costed at total ÷ quantity', ['lines' => $lines->count()]);
        }
    }

    public function down(): void
    {
        //
    }
};
