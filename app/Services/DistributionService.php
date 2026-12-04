<?php

namespace App\Services;

use App\Models\ChartOfAccount;
use App\Models\CurrentStock;
use App\Models\CurrentStockByBatch;
use App\Models\GoodsIssue;
use App\Models\GoodsIssueItem;
use App\Models\InventoryLedgerEntry;
use App\Models\JournalEntry;
use App\Models\SalesSettlement;
use App\Models\StockBatch;
use App\Models\StockMovement;
use App\Models\StockValuationLayer;
use App\Models\VanStockBalance;
use App\Models\VanStockBatch;
use App\Services\BankRegister\SettlementBankRegisterSync;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class DistributionService
{
    public function __construct(
        private StockValuationService $stockValuation,
        private InventoryService $inventoryService,
        private GoodsIssueStockCheck $stockCheck,
    ) {}

    /**
     * Post Goods Issue to transfer inventory from warehouse to vehicle
     * NOW WITH BATCH TRACKING AND PROMOTIONAL PRIORITY
     */
    public function postGoodsIssue(GoodsIssue $goodsIssue): array
    {
        try {
            DB::beginTransaction();

            if ($goodsIssue->status === 'issued') {
                throw new \Exception('Goods Issue is already posted');
            }

            if ($goodsIssue->status === 'cancelled') {
                throw new \Exception('Cannot post cancelled Goods Issue');
            }

            // Every line is checked before any stock moves, so all shortfalls are named at once.
            $this->stockCheck->assertCovered($goodsIssue->items, (int) $goodsIssue->warehouse_id, (string) $goodsIssue->issue_number);

            $totalIssueCost = 0.0;
            $totalIssueValue = 0.0;

            foreach ($goodsIssue->items as $item) {
                // Lock CurrentStock row to prevent race conditions
                $warehouseStock = CurrentStock::where('product_id', $item->product_id)
                    ->where('warehouse_id', $goodsIssue->warehouse_id)
                    ->lockForUpdate()
                    ->first();

                // When exclude_promotional is set, validate against non-promotional stock only
                if ($item->exclude_promotional) {
                    $availableNonPromoStock = StockValuationLayer::where('product_id', $item->product_id)
                        ->where('warehouse_id', $goodsIssue->warehouse_id)
                        ->where('is_depleted', false)
                        ->where('quantity_remaining', '>', 0)
                        ->where('is_promotional', false)
                        ->sum('quantity_remaining');

                    if ($availableNonPromoStock < $item->quantity_issued) {
                        throw new \Exception("Insufficient non-promotional stock for {$this->productName($item->product_id)}. Available (non-promo): {$availableNonPromoStock}, Required: {$item->quantity_issued}");
                    }
                } elseif (! $warehouseStock || $warehouseStock->quantity_on_hand < $item->quantity_issued) {
                    throw new \Exception("Insufficient stock for {$this->productName($item->product_id)}. Available: ".($warehouseStock->quantity_on_hand ?? 0).", Required: {$item->quantity_issued}");
                }

                // Allocate stock from batches with PROMOTIONAL PRIORITY
                $batchAllocations = $this->allocateStockFromBatches(
                    $item->product_id,
                    $goodsIssue->warehouse_id,
                    $item->quantity_issued,
                    (bool) $item->exclude_promotional
                );

                if ($batchAllocations['total_allocated'] < $item->quantity_issued) {
                    throw new \Exception("Could not allocate sufficient stock from batches for {$this->productName($item->product_id)}");
                }

                // Create stock movements for each batch
                foreach ($batchAllocations['batches'] as $batchAllocation) {
                    $batch = $batchAllocation['batch'];
                    $qtyFromBatch = $batchAllocation['quantity'];
                    $lineCost = (float) $qtyFromBatch * (float) $batch->unit_cost;
                    $effectiveSellingPrice = $batch->is_promotional
                        ? ((float) ($batch->promotional_selling_price ?? $batch->selling_price))
                        : (float) $batch->selling_price;

                    $totalIssueCost += $lineCost;
                    $totalIssueValue += $qtyFromBatch * $effectiveSellingPrice;

                    // Create stock movement - OUT from warehouse
                    StockMovement::create([
                        'movement_type' => 'transfer',
                        'reference_type' => 'App\Models\GoodsIssue',
                        'reference_id' => $goodsIssue->id,
                        'goods_issue_item_id' => $item->id,
                        'movement_date' => $goodsIssue->issue_date,
                        'product_id' => $item->product_id,
                        'stock_batch_id' => $batch->id,
                        'warehouse_id' => $goodsIssue->warehouse_id,
                        'vehicle_id' => $goodsIssue->vehicle_id,
                        'quantity' => -$qtyFromBatch,
                        'uom_id' => $item->uom_id,
                        'unit_cost' => $batch->unit_cost,
                        'total_value' => round($qtyFromBatch * (float) $batch->unit_cost, 4),
                        'created_by' => auth()->id() ?? 1,
                    ]);

                    // Lock and update current_stock_by_batch
                    $stockByBatch = CurrentStockByBatch::where('stock_batch_id', $batch->id)
                        ->where('warehouse_id', $goodsIssue->warehouse_id)
                        ->lockForUpdate()
                        ->first();

                    if ($stockByBatch) {
                        $qtyBefore = (float) $stockByBatch->quantity_on_hand;
                        $stockByBatch->quantity_on_hand -= $qtyFromBatch;
                        if ($stockByBatch->quantity_on_hand <= 0) {
                            $stockByBatch->quantity_on_hand = 0;
                            $stockByBatch->total_value = 0.0;
                            $stockByBatch->status = 'depleted';
                        } else {
                            $ratio = $qtyBefore > 0 ? $stockByBatch->quantity_on_hand / $qtyBefore : 0;
                            $stockByBatch->total_value = round((float) ($stockByBatch->total_value ?? 0) * $ratio, 4);
                        }
                        $stockByBatch->last_updated = now();
                        $stockByBatch->save();
                    }

                    // A batch can hold more than one layer, so hand the whole
                    // amount to the service and let it spill across them.
                    $this->stockValuation->consumeBatch($batch->id, $goodsIssue->warehouse_id, $qtyFromBatch);

                    // Record inventory ledger entries for this specific batch (double-entry)
                    $ledgerService = app(InventoryLedgerService::class);
                    $ledgerService->recordIssue(
                        $item->product_id,
                        $goodsIssue->warehouse_id,
                        $goodsIssue->vehicle_id,
                        $goodsIssue->employee_id,
                        $qtyFromBatch,
                        $batch->unit_cost,
                        $goodsIssue->id,
                        $goodsIssue->issue_date,
                        "GI {$goodsIssue->issue_number} - Batch {$batch->batch_code}",
                        $batch->id  // Pass batch ID for traceability
                    );
                }

                // Recalculate CurrentStock from current_stock_by_batch
                $this->syncCurrentStockFromValuationLayers($item->product_id, $goodsIssue->warehouse_id);

                // Update or create van stock balance (aggregate, not batch-specific)
                $vanStock = VanStockBalance::firstOrNew([
                    'vehicle_id' => $goodsIssue->vehicle_id,
                    'product_id' => $item->product_id,
                ]);

                // Set opening balance if this is first issue of the day
                if ($vanStock->quantity_on_hand == 0 && ! $vanStock->exists) {
                    $vanStock->opening_balance = 0;
                }

                $this->addToVanStock($vanStock, (float) $item->quantity_issued, $batchAllocations['batches']);

                // Update latest issue details
                $vanStock->last_issue_number = $goodsIssue->issue_number;
                $vanStock->last_unit_cost = $this->allocatedUnitCost($batchAllocations['batches'], (float) $item->quantity_issued);
                $vanStock->last_selling_price = $item->selling_price;

                $vanStock->last_updated = now();
                $vanStock->save();

                // Create granular VanStockBatch record
                VanStockBatch::create([
                    'vehicle_id' => $goodsIssue->vehicle_id,
                    'product_id' => $item->product_id,
                    'goods_issue_item_id' => $item->id,
                    'goods_issue_number' => $goodsIssue->issue_number,
                    'quantity_on_hand' => $item->quantity_issued,
                    'unit_cost' => $this->allocatedUnitCost($batchAllocations['batches'], (float) $item->quantity_issued),
                    'selling_price' => $item->selling_price,
                ]);
                // Note: Ledger recording is now done at batch level inside the batch loop above
            }

            // Round totals to 2 decimals for GL
            $totalIssueCost = round($totalIssueCost, 2);
            $totalIssueValue = round($totalIssueValue, 2);

            // Create GL transfer entry: Dr 1155 Van Stock, Cr 1151 Stock In Hand
            $journalEntry = $this->createGoodsIssueJournalEntry($goodsIssue, $totalIssueCost);

            // Update goods issue status
            $goodsIssue->update([
                'status' => 'issued',
                'posted_at' => now(),
            ]);

            DB::commit();

            return [
                'success' => true,
                'message' => "Goods Issue {$goodsIssue->issue_number} posted successfully with promotional priority and GL posted",
                'data' => $goodsIssue->fresh(),
            ];

        } catch (\Exception $e) {
            DB::rollBack();
            Log::error('Failed to post goods issue: '.$e->getMessage(), [
                'goods_issue_id' => $goodsIssue->id ?? null,
                'trace' => $e->getTraceAsString(),
            ]);

            return [
                'success' => false,
                'message' => 'Failed to post Goods Issue: '.$e->getMessage(),
                'data' => null,
            ];
        }
    }

    /**
     * Post supplementary items added to an already-issued Goods Issue.
     * Runs the same stock pipeline as postGoodsIssue() but ONLY for the new items.
     * Existing stock movements / journal entry are untouched.
     *
     * Creates a separate journal entry with reference 'GI-XXXX-S{n}' so the audit
     * trail clearly distinguishes supplementary postings from the original.
     *
     * @param  Collection<int, GoodsIssueItem>  $newItems
     */
    public function postSupplementaryItems(GoodsIssue $goodsIssue, Collection $newItems): array
    {
        try {
            DB::beginTransaction();

            // Re-read under lock: a reversal may have cancelled the issue since it was loaded.
            $goodsIssue = GoodsIssue::whereKey($goodsIssue->id)->lockForUpdate()->firstOrFail();

            if ($goodsIssue->status !== 'issued') {
                throw new \Exception('Supplementary posting requires the Goods Issue to be in issued status');
            }

            if ($newItems->isEmpty()) {
                throw new \Exception('No supplementary items to post');
            }

            $this->stockCheck->assertCovered($newItems, (int) $goodsIssue->warehouse_id, (string) $goodsIssue->issue_number);

            $totalIssueCost = 0.0;

            foreach ($newItems as $item) {
                // Lock CurrentStock row to prevent race conditions
                $warehouseStock = CurrentStock::where('product_id', $item->product_id)
                    ->where('warehouse_id', $goodsIssue->warehouse_id)
                    ->lockForUpdate()
                    ->first();

                if ($item->exclude_promotional) {
                    $availableNonPromoStock = StockValuationLayer::where('product_id', $item->product_id)
                        ->where('warehouse_id', $goodsIssue->warehouse_id)
                        ->where('is_depleted', false)
                        ->where('quantity_remaining', '>', 0)
                        ->where('is_promotional', false)
                        ->sum('quantity_remaining');

                    if ($availableNonPromoStock < $item->quantity_issued) {
                        throw new \Exception("Insufficient non-promotional stock for {$this->productName($item->product_id)}. Available (non-promo): {$availableNonPromoStock}, Required: {$item->quantity_issued}");
                    }
                } elseif (! $warehouseStock || $warehouseStock->quantity_on_hand < $item->quantity_issued) {
                    throw new \Exception("Insufficient stock for {$this->productName($item->product_id)}. Available: ".($warehouseStock->quantity_on_hand ?? 0).", Required: {$item->quantity_issued}");
                }

                $batchAllocations = $this->allocateStockFromBatches(
                    $item->product_id,
                    $goodsIssue->warehouse_id,
                    $item->quantity_issued,
                    (bool) $item->exclude_promotional
                );

                if ($batchAllocations['total_allocated'] < $item->quantity_issued) {
                    throw new \Exception("Could not allocate sufficient stock from batches for {$this->productName($item->product_id)}");
                }

                foreach ($batchAllocations['batches'] as $batchAllocation) {
                    $batch = $batchAllocation['batch'];
                    $qtyFromBatch = $batchAllocation['quantity'];
                    $lineCost = (float) $qtyFromBatch * (float) $batch->unit_cost;

                    $totalIssueCost += $lineCost;

                    StockMovement::create([
                        'movement_type' => 'transfer',
                        'reference_type' => 'App\Models\GoodsIssue',
                        'reference_id' => $goodsIssue->id,
                        'goods_issue_item_id' => $item->id,
                        'movement_date' => $goodsIssue->issue_date,
                        'product_id' => $item->product_id,
                        'stock_batch_id' => $batch->id,
                        'warehouse_id' => $goodsIssue->warehouse_id,
                        'vehicle_id' => $goodsIssue->vehicle_id,
                        'quantity' => -$qtyFromBatch,
                        'uom_id' => $item->uom_id,
                        'unit_cost' => $batch->unit_cost,
                        'total_value' => round($qtyFromBatch * (float) $batch->unit_cost, 4),
                        'created_by' => auth()->id() ?? 1,
                    ]);

                    $stockByBatch = CurrentStockByBatch::where('stock_batch_id', $batch->id)
                        ->where('warehouse_id', $goodsIssue->warehouse_id)
                        ->lockForUpdate()
                        ->first();

                    if ($stockByBatch) {
                        $qtyBefore = (float) $stockByBatch->quantity_on_hand;
                        $stockByBatch->quantity_on_hand -= $qtyFromBatch;
                        if ($stockByBatch->quantity_on_hand <= 0) {
                            $stockByBatch->quantity_on_hand = 0;
                            $stockByBatch->total_value = 0.0;
                            $stockByBatch->status = 'depleted';
                        } else {
                            $ratio = $qtyBefore > 0 ? $stockByBatch->quantity_on_hand / $qtyBefore : 0;
                            $stockByBatch->total_value = round((float) ($stockByBatch->total_value ?? 0) * $ratio, 4);
                        }
                        $stockByBatch->last_updated = now();
                        $stockByBatch->save();
                    }

                    $this->stockValuation->consumeBatch($batch->id, $goodsIssue->warehouse_id, $qtyFromBatch);

                    $ledgerService = app(InventoryLedgerService::class);
                    $ledgerService->recordIssue(
                        $item->product_id,
                        $goodsIssue->warehouse_id,
                        $goodsIssue->vehicle_id,
                        $goodsIssue->employee_id,
                        $qtyFromBatch,
                        $batch->unit_cost,
                        $goodsIssue->id,
                        $goodsIssue->issue_date,
                        "GI {$goodsIssue->issue_number} (supp) - Batch {$batch->batch_code}",
                        $batch->id
                    );
                }

                $this->syncCurrentStockFromValuationLayers($item->product_id, $goodsIssue->warehouse_id);

                // Update or create van stock balance (aggregate, not batch-specific)
                $vanStock = VanStockBalance::firstOrNew([
                    'vehicle_id' => $goodsIssue->vehicle_id,
                    'product_id' => $item->product_id,
                ]);

                if ($vanStock->quantity_on_hand == 0 && ! $vanStock->exists) {
                    $vanStock->opening_balance = 0;
                }

                $this->addToVanStock($vanStock, (float) $item->quantity_issued, $batchAllocations['batches']);

                $vanStock->last_issue_number = $goodsIssue->issue_number;
                $vanStock->last_unit_cost = $this->allocatedUnitCost($batchAllocations['batches'], (float) $item->quantity_issued);
                $vanStock->last_selling_price = $item->selling_price;
                $vanStock->last_updated = now();
                $vanStock->save();

                VanStockBatch::create([
                    'vehicle_id' => $goodsIssue->vehicle_id,
                    'product_id' => $item->product_id,
                    'goods_issue_item_id' => $item->id,
                    'goods_issue_number' => $goodsIssue->issue_number,
                    'quantity_on_hand' => $item->quantity_issued,
                    'unit_cost' => $this->allocatedUnitCost($batchAllocations['batches'], (float) $item->quantity_issued),
                    'selling_price' => $item->selling_price,
                ]);

                $item->update(['supplementary_posted_at' => now()]);
            }

            $totalIssueCost = round($totalIssueCost, 2);

            // Create a SEPARATE journal entry for the supplementary posting.
            $this->createSupplementaryGoodsIssueJournalEntry($goodsIssue, $totalIssueCost);

            DB::commit();

            return [
                'success' => true,
                'message' => "Supplementary items posted for Goods Issue {$goodsIssue->issue_number}",
                'data' => $goodsIssue->fresh(),
            ];
        } catch (\Exception $e) {
            DB::rollBack();
            Log::error('Failed to post supplementary goods issue items: '.$e->getMessage(), [
                'goods_issue_id' => $goodsIssue->id ?? null,
                'trace' => $e->getTraceAsString(),
            ]);

            return [
                'success' => false,
                'message' => 'Failed to post supplementary items: '.$e->getMessage(),
                'data' => null,
            ];
        }
    }

    /**
     * The cost per unit of what actually left the warehouse: the FIFO batches' costs weighted by the
     * quantity taken from each, which is what the GL moved to Van Stock.
     *
     * @param  array<int, array{batch: StockBatch, quantity: float|int|string}>  $allocations
     */
    private function allocatedUnitCost(array $allocations, float $quantity): float
    {
        if ($quantity <= 0) {
            return 0.0;
        }

        $allocatedValue = collect($allocations)->sum(fn (array $allocation) => (float) $allocation['quantity'] * (float) $allocation['batch']->unit_cost);

        return round($allocatedValue / $quantity, 2);
    }

    /**
     * Add an issue line to the van's balance, averaging its cost with what the van already
     * holds (stock carried over, or the main issue when this is a supplementary line) rather
     * than overwriting it with the new line's cost.
     *
     * @param  array<int, array{batch: StockBatch, quantity: float}>  $allocations
     */
    private function addToVanStock(VanStockBalance $vanStock, float $quantity, array $allocations): void
    {
        $addedValue = collect($allocations)->sum(fn (array $allocation) => (float) $allocation['quantity'] * (float) $allocation['batch']->unit_cost);
        $heldQuantity = max(0.0, (float) $vanStock->quantity_on_hand);
        $newQuantity = $heldQuantity + $quantity;

        $vanStock->average_cost = $newQuantity > 0
            ? ($heldQuantity * (float) $vanStock->average_cost + $addedValue) / $newQuantity
            : 0;
        $vanStock->quantity_on_hand = (float) $vanStock->quantity_on_hand + $quantity;
    }

    /**
     * Create a separate journal entry for supplementary items posted on an existing GI.
     * Reference is 'GI-XXXX-S{n}' where n increments for each supplementary posting.
     */
    public function createSupplementaryGoodsIssueJournalEntry(GoodsIssue $goodsIssue, float $totalIssueCost)
    {
        if ($totalIssueCost <= 0) {
            Log::warning('Skipping supplementary GI JE with zero or negative cost', [
                'goods_issue_id' => $goodsIssue->id,
                'total_cost' => $totalIssueCost,
            ]);

            return null;
        }

        $goodsIssue->loadMissing(['stockInHandAccount', 'vanStockAccount', 'employee', 'vehicle', 'issuedBy']);

        $stockInHand = $goodsIssue->stockInHandAccount
            ?: ChartOfAccount::where('account_code', '1151')->first();
        $vanStock = $goodsIssue->vanStockAccount
            ?: ChartOfAccount::where('account_code', '1155')->first();

        if (! $stockInHand || ! $vanStock) {
            throw new \Exception('Goods Issue is missing GL accounts. Please set Stock In Hand and Van Stock accounts.');
        }

        // Determine next supplementary sequence number for this GI
        $existingSuppCount = JournalEntry::where('reference', 'like', $goodsIssue->issue_number.'-S%')
            ->pluck('reference')
            ->filter(fn (string $reference) => $goodsIssue->ownsJournalReference($reference))
            ->count();
        $sequence = $existingSuppCount + 1;
        $reference = "{$goodsIssue->issue_number}-S{$sequence}";

        $costCenterId = optional($goodsIssue->employee)->cost_center_id;
        $employeeName = $goodsIssue->employee->name ?? 'N/A';
        $createdBy = auth()->user()->name ?? 'System';
        $vehicleNumber = $goodsIssue->vehicle->vehicle_number ?? 'N/A';

        $lines = [
            [
                'line_no' => 1,
                'account_id' => $vanStock->id,
                'debit' => $totalIssueCost,
                'credit' => 0,
                'description' => 'Supplementary transfer to van stock (vehicle '.$vehicleNumber.'; salesman '.$employeeName.')',
                'cost_center_id' => $costCenterId,
            ],
            [
                'line_no' => 2,
                'account_id' => $stockInHand->id,
                'debit' => 0,
                'credit' => $totalIssueCost,
                'description' => 'Supplementary transfer from warehouse stock (issued by '.$createdBy.')',
                'cost_center_id' => $costCenterId,
            ],
        ];

        $journalEntryData = [
            // Dated with the issue, like its stock movements and the main transfer entry; a
            // GI keyed in late would otherwise carry its top-up in a later month's ledger.
            'entry_date' => $goodsIssue->issue_date,
            'reference' => $reference,
            'description' => 'Supplementary Goods Issue #'.$reference.' - Additional items to vehicle '.$vehicleNumber.' (Salesman: '.$employeeName.')',
            'lines' => $lines,
            'auto_post' => true,
        ];

        $accountingService = app(AccountingService::class);
        $result = $accountingService->createJournalEntry($journalEntryData);

        if (! $result['success']) {
            throw new \Exception($result['message'] ?? 'Failed to create supplementary journal entry for goods issue');
        }

        // Log::info('Supplementary Goods Issue JE created', [
        // 'goods_issue_id' => $goodsIssue->id,
        // 'reference' => $reference,
        // 'amount' => $totalIssueCost,
        // ]);

        return $result['data'];
    }

    /**
     * Create accounting journal entry for a posted goods issue.
     * Dr Van Stock (1155) / Cr Stock In Hand (1151) for the cost total.
     */
    public function createGoodsIssueJournalEntry(GoodsIssue $goodsIssue, float $totalIssueCost)
    {
        try {
            if ($totalIssueCost <= 0) {
                Log::warning('Skipping goods issue JE with zero or negative cost', [
                    'goods_issue_id' => $goodsIssue->id,
                    'total_cost' => $totalIssueCost,
                ]);

                return null;
            }

            // Required accounts and context are stored per-record on goods_issues
            $goodsIssue->loadMissing(['stockInHandAccount', 'vanStockAccount', 'employee', 'vehicle', 'issuedBy']);
            $stockInHand = $goodsIssue->stockInHandAccount;
            $vanStock = $goodsIssue->vanStockAccount;

            // Fallback: resolve defaults by account_code if not already set on the record (keeps legacy data/tests working)
            if (! $stockInHand) {
                $stockInHand = ChartOfAccount::where('account_code', '1151')->first();
                if ($stockInHand) {
                    $goodsIssue->stock_in_hand_account_id = $stockInHand->id;
                    $goodsIssue->save();
                }
            }

            if (! $vanStock) {
                $vanStock = ChartOfAccount::where('account_code', '1155')->first();
                if ($vanStock) {
                    $goodsIssue->van_stock_account_id = $vanStock->id;
                    $goodsIssue->save();
                }
            }

            if (! $stockInHand || ! $vanStock) {
                Log::error('Goods Issue missing configured GL accounts', [
                    'goods_issue_id' => $goodsIssue->id,
                    'stock_in_hand_account_id' => $goodsIssue->stock_in_hand_account_id,
                    'van_stock_account_id' => $goodsIssue->van_stock_account_id,
                ]);

                throw new \Exception('Goods Issue is missing GL accounts. Please set Stock In Hand and Van Stock accounts.');
            }

            $costCenterId = optional($goodsIssue->employee)->cost_center_id;

            $employeeName = $goodsIssue->employee->name ?? 'N/A';
            $createdBy = $goodsIssue->issuedBy->name ?? 'System';
            $vehicleNumber = $goodsIssue->vehicle->vehicle_number ?? 'N/A';

            $lines = [
                [
                    'line_no' => 1,
                    'account_id' => $vanStock->id,
                    'debit' => $totalIssueCost,
                    'credit' => 0,
                    'description' => 'Transfer to van stock (vehicle '.$vehicleNumber.'; salesman '.$employeeName.')',
                    'cost_center_id' => $costCenterId,
                ],
                [
                    'line_no' => 2,
                    'account_id' => $stockInHand->id,
                    'debit' => 0,
                    'credit' => $totalIssueCost,
                    'description' => 'Transfer from warehouse stock (issued by '.$createdBy.')',
                    'cost_center_id' => $costCenterId,
                ],
            ];

            $journalEntryData = [
                'entry_date' => $goodsIssue->issue_date,
                'reference' => $goodsIssue->issue_number,
                'description' => 'Goods Issue #'.$goodsIssue->issue_number.' - Transfer to vehicle '.$vehicleNumber.' (Salesman: '.$employeeName.'; Created by: '.$createdBy.')',
                'lines' => $lines,
                'auto_post' => true,
            ];

            $accountingService = app(AccountingService::class);
            $result = $accountingService->createJournalEntry($journalEntryData);

            if (! $result['success']) {
                throw new \Exception($result['message'] ?? 'Failed to create journal entry for goods issue');
            }

            // Log::info('Goods Issue JE created', [
            // 'goods_issue_id' => $goodsIssue->id,
            // 'journal_entry_id' => $result['data']->id ?? null,
            // 'amount' => $totalIssueCost,
            // ]);

            return $result['data'];
        } catch (\Exception $e) {
            Log::error('Error creating Goods Issue JE: '.$e->getMessage(), [
                'goods_issue_id' => $goodsIssue->id ?? null,
            ]);

            // Re-throw so outer transaction can roll back
            throw $e;
        }
    }

    /**
     * Allocate stock from batches with PROMOTIONAL PRIORITY
     * Priority order: 1 (promotional) → 2 → 3 → ... → 99 (regular)
     *
     * @return array ['batches' => [...], 'total_allocated' => float]
     */
    private function productName(int|string $productId): string
    {
        $product = DB::table('products')->where('id', $productId)->first(['product_code', 'product_name']);

        return $product ? "{$product->product_code} – {$product->product_name}" : "product #{$productId}";
    }

    private function allocateStockFromBatches(int $productId, int $warehouseId, float $quantityNeeded, bool $excludePromotional = false): array
    {
        $allocations = [];
        $remainingQty = $quantityNeeded;

        // Get available batches ordered by PROMOTIONAL PRIORITY, then FIFO
        $query = CurrentStockByBatch::where('product_id', $productId)
            ->where('warehouse_id', $warehouseId)
            ->where('quantity_on_hand', '>', 0)
            ->where('status', 'active')
            ->with('stockBatch');

        if ($excludePromotional) {
            $query->where('is_promotional', false);
        }

        $batches = $query->get()
            ->sortBy(function ($stockByBatch) {
                $batch = $stockByBatch->stockBatch;

                // Sort by: priority_order ASC (1 before 99), then receipt_date ASC (FIFO)
                return [
                    $batch->priority_order ?? 99,
                    $batch->receipt_date ?? '9999-12-31',
                ];
            });

        foreach ($batches as $stockByBatch) {
            if ($remainingQty <= 0) {
                break;
            }

            $batch = $stockByBatch->stockBatch;
            $availableQty = $stockByBatch->quantity_on_hand;
            $qtyToAllocate = min($remainingQty, $availableQty);

            $allocations[] = [
                'batch' => $batch,
                'quantity' => $qtyToAllocate,
                'is_promotional' => $batch->is_promotional ?? false,
                'priority_order' => $batch->priority_order ?? 99,
            ];

            $remainingQty -= $qtyToAllocate;
        }

        return [
            'batches' => $allocations,
            'total_allocated' => $quantityNeeded - $remainingQty,
        ];
    }

    /**
     * Sync CurrentStock for a product/warehouse.
     *
     * One implementation lives in InventoryService; the copies that used to sit
     * here and in SalesSettlementRevertService drifted apart from it.
     */
    private function syncCurrentStockFromValuationLayers(int $productId, int $warehouseId): void
    {
        $this->inventoryService->syncCurrentStockFromValuationLayers($productId, $warehouseId);
    }

    /**
     * Post Sales Settlement to record sales, returns, and update inventory
     * WITH BATCH TRACKING - Returns and shortages go back to SAME batch
     */
    public function postSalesSettlement(SalesSettlement $settlement): array
    {
        try {
            DB::beginTransaction();

            // Read the status from the locked row, not from the model the request loaded: two posts of the same
            // settlement (a double click, a resent form) then queue here and the second finds it posted.
            $lockedStatus = SalesSettlement::whereKey($settlement->id)->lockForUpdate()->value('status');

            if ($lockedStatus !== 'draft') {
                throw new \Exception('Sales Settlement is already posted');
            }

            // An attachment can be made compulsory per section in .env (SS_*_ATTACHMENT=true).
            if ($missing = SettlementAttachmentService::missingRequired($settlement)) {
                throw new \Exception('This settlement cannot be posted until the required attachments are added. '.implode('. ', $missing).'.');
            }

            // Hold the goods issue, as Add More Items and a reversal do, so neither can change
            // what is on the van while these settlement lines are being posted against it.
            GoodsIssue::whereKey($settlement->goods_issue_id)->lockForUpdate()->first();

            // Load relationships including batch details
            $settlement->load(['items.goodsIssueItem', 'items.product', 'items.batches.stockBatch']);

            // Validate financial integrity before any stock or GL operations
            $this->validateSettlementForPosting($settlement);

            // Calculate and store gross profit
            $totalGrossProfit = 0;

            // Process each product settlement
            foreach ($settlement->items as $item) {
                // Reduce van stock by quantity sold
                $vanStock = VanStockBalance::where('vehicle_id', $settlement->vehicle_id)
                    ->where('product_id', $item->product_id)
                    ->lockForUpdate()
                    ->first();

                if (! $vanStock) {
                    throw new \Exception("No van stock found for {$this->productName($item->product_id)}");
                }

                $totalToReduce = $item->quantity_sold + $item->quantity_returned + $item->quantity_shortage;
                if ($vanStock->quantity_on_hand < $totalToReduce) {
                    throw new \Exception("Insufficient van stock for {$this->productName($item->product_id)}. Available: {$vanStock->quantity_on_hand}, Required: {$totalToReduce}");
                }

                // Get UOM from goods issue item if available, otherwise from product
                $uomId = $item->goodsIssueItem?->uom_id ?? $item->product->base_uom_id ?? 1;

                // Check if batch-level quantities are populated
                $batchSoldTotal = $item->batches->sum('quantity_sold');
                $batchReturnedTotal = $item->batches->sum('quantity_returned');
                $batchShortageTotal = $item->batches->sum('quantity_shortage');

                // If batch totals are zero but item totals are non-zero, distribute to first batch
                $useFallback = ($batchSoldTotal == 0 && $batchReturnedTotal == 0 && $batchShortageTotal == 0)
                    && ($item->quantity_sold > 0 || $item->quantity_returned > 0 || $item->quantity_shortage > 0);

                // Process using ACTUAL BATCH DATA from sales_settlement_item_batches
                $isFirstBatch = true;
                foreach ($item->batches as $itemBatch) {
                    $batch = $itemBatch->stockBatch;
                    if (! $batch) {
                        continue;
                    }

                    // Determine quantities to use (fallback to item-level for first batch if batch-level is empty)
                    $soldQty = $useFallback && $isFirstBatch ? (float) $item->quantity_sold : (float) $itemBatch->quantity_sold;
                    $returnedQty = $useFallback && $isFirstBatch ? (float) $item->quantity_returned : (float) $itemBatch->quantity_returned;
                    $shortageQty = $useFallback && $isFirstBatch ? (float) $item->quantity_shortage : (float) $itemBatch->quantity_shortage;

                    // Update batch record if using fallback values
                    if ($useFallback && $isFirstBatch) {
                        $itemBatch->update([
                            'quantity_sold' => $soldQty,
                            'quantity_returned' => $returnedQty,
                            'quantity_shortage' => $shortageQty,
                        ]);
                    }

                    $isFirstBatch = false;

                    // 1. SALES: Create stock movement for sold quantities from this batch
                    if ($soldQty > 0) {
                        StockMovement::create([
                            'movement_type' => 'sale',
                            'reference_type' => 'App\Models\SalesSettlement',
                            'reference_id' => $settlement->id,
                            'movement_date' => $settlement->settlement_date,
                            'product_id' => $item->product_id,
                            'stock_batch_id' => $batch->id,
                            'warehouse_id' => $settlement->warehouse_id,
                            'vehicle_id' => $settlement->vehicle_id,
                            'quantity' => -$soldQty,
                            'uom_id' => $uomId,
                            'unit_cost' => $itemBatch->unit_cost,
                            'total_value' => round($soldQty * (float) $itemBatch->unit_cost, 4),
                            'created_by' => auth()->id() ?? 1,
                        ]);
                    }

                    // 2. RETURNS: Go back to SAME batch (not random allocation)
                    if ($returnedQty > 0) {
                        $returnMovement = StockMovement::create([
                            'movement_type' => 'return',
                            'reference_type' => 'App\Models\SalesSettlement',
                            'reference_id' => $settlement->id,
                            'movement_date' => $settlement->settlement_date,
                            'product_id' => $item->product_id,
                            'stock_batch_id' => $batch->id,
                            'warehouse_id' => $settlement->warehouse_id,
                            'vehicle_id' => $settlement->vehicle_id,
                            'quantity' => $returnedQty, // Positive for return
                            'uom_id' => $uomId,
                            'unit_cost' => $itemBatch->unit_cost,
                            'total_value' => round($returnedQty * (float) $itemBatch->unit_cost, 4),
                            'created_by' => auth()->id() ?? 1,
                        ]);

                        // Update current_stock_by_batch - returns go to SAME batch
                        $stockByBatch = CurrentStockByBatch::where('stock_batch_id', $batch->id)
                            ->where('warehouse_id', $settlement->warehouse_id)
                            ->lockForUpdate()
                            ->first();

                        $restoredValue = round($returnedQty * (float) $itemBatch->unit_cost, 4);

                        if ($stockByBatch) {
                            $stockByBatch->quantity_on_hand += $returnedQty;
                            $stockByBatch->total_value = round((float) ($stockByBatch->total_value ?? 0) + $restoredValue, 4);
                            $stockByBatch->status = 'active';
                            $stockByBatch->last_updated = now();
                            $stockByBatch->save();
                        } else {
                            // Create new stock by batch record if not exists
                            CurrentStockByBatch::create([
                                'stock_batch_id' => $batch->id,
                                'product_id' => $item->product_id,
                                'warehouse_id' => $settlement->warehouse_id,
                                'quantity_on_hand' => $returnedQty,
                                'unit_cost' => $itemBatch->unit_cost,
                                'total_value' => $restoredValue,
                                'status' => 'active',
                                'last_updated' => now(),
                            ]);
                        }

                        // Returned stock goes back into the batch's layers,
                        // newest first; the service never drops the remainder.
                        $this->stockValuation->restoreBatch(
                            $batch->id,
                            $settlement->warehouse_id,
                            $returnedQty,
                            (float) $itemBatch->unit_cost,
                            $returnMovement->id
                        );
                    }

                    // 3. SHORTAGES: Record as loss from SAME batch
                    if ($shortageQty > 0) {
                        StockMovement::create([
                            'movement_type' => 'shortage', // New type for clarity
                            'reference_type' => 'App\Models\SalesSettlement',
                            'reference_id' => $settlement->id,
                            'movement_date' => $settlement->settlement_date,
                            'product_id' => $item->product_id,
                            'stock_batch_id' => $batch->id,
                            'warehouse_id' => $settlement->warehouse_id,
                            'vehicle_id' => $settlement->vehicle_id,
                            'quantity' => -$shortageQty, // Negative for loss
                            'uom_id' => $uomId,
                            'unit_cost' => $itemBatch->unit_cost,
                            'total_value' => round($shortageQty * (float) $itemBatch->unit_cost, 4),
                            'created_by' => auth()->id() ?? 1,
                        ]);
                    }

                    // Record inventory ledger entries at batch level (double-entry)
                    $inventoryLedgerService = app(InventoryLedgerService::class);

                    // Record sale for this batch
                    if ($soldQty > 0) {
                        $inventoryLedgerService->recordSale(
                            $item->product_id,
                            $settlement->vehicle_id,
                            $settlement->employee_id,
                            $soldQty,
                            $itemBatch->unit_cost,
                            $settlement->id,
                            $settlement->settlement_date,
                            "Sale - SS {$settlement->settlement_number} - Batch {$batch->batch_code}",
                            $batch->id
                        );
                    }

                    // Record return for this batch (double-entry: out from vehicle, in to warehouse)
                    if ($returnedQty > 0) {
                        $inventoryLedgerService->recordReturn(
                            $item->product_id,
                            $settlement->warehouse_id,
                            $settlement->vehicle_id,
                            $settlement->employee_id,
                            $returnedQty,
                            $itemBatch->unit_cost,
                            $settlement->id,
                            $settlement->settlement_date,
                            "Return - SS {$settlement->settlement_number} - Batch {$batch->batch_code}",
                            $batch->id
                        );
                    }

                    // Record shortage for this batch
                    if ($shortageQty > 0) {
                        $inventoryLedgerService->recordShortage(
                            $item->product_id,
                            $settlement->vehicle_id,
                            $settlement->employee_id,
                            $shortageQty,
                            $itemBatch->unit_cost,
                            $settlement->id,
                            $settlement->settlement_date,
                            "Shortage - SS {$settlement->settlement_number} - Batch {$batch->batch_code}",
                            $batch->id
                        );
                    }
                }

                // Update van stock - subtract all quantities (sold + returned + shortage)
                $vanStock->quantity_on_hand -= $totalToReduce;
                $vanStock->last_updated = now();
                $vanStock->save();

                // Reduce VanStockBatch (FIFO)
                $qtyToReduceFromBatch = $totalToReduce;
                $vanStockBatches = VanStockBatch::where('vehicle_id', $settlement->vehicle_id)
                    ->where('product_id', $item->product_id)
                    ->where('quantity_on_hand', '>', 0)
                    ->orderBy('created_at')
                    ->lockForUpdate()
                    ->get();

                foreach ($vanStockBatches as $vsBatch) {
                    if ($qtyToReduceFromBatch <= 0) {
                        break;
                    }

                    $deduct = min($vsBatch->quantity_on_hand, $qtyToReduceFromBatch);
                    $vsBatch->quantity_on_hand -= $deduct;
                    $vsBatch->save();

                    $qtyToReduceFromBatch -= $deduct;
                }

                // Sync warehouse CurrentStock from valuation layers for returns/shortages
                if ($item->quantity_returned > 0 || $item->quantity_shortage > 0) {
                    $this->syncCurrentStockFromValuationLayers($item->product_id, $settlement->warehouse_id);
                }

                // Calculate gross profit for this item
                $itemGrossProfit = $item->total_sales_value - $item->total_cogs;
                $totalGrossProfit += $itemGrossProfit;
                // Note: Ledger recording is now done at batch level inside the batch loop above
            }

            // Calculate total COGS
            $totalCOGS = $settlement->items->sum('total_cogs');

            // Create accounting journal entry
            $journalEntry = $this->createSalesJournalEntry($settlement);
            if (! $journalEntry) {
                throw new \Exception('Failed to create journal entry for Sales Settlement.');
            }

            // Process ledger entries for credit sales
            $ledgerService = app(LedgerService::class);
            $ledgerService->processSalesSettlement($settlement);

            // Recalculate cash_sales_amount: total_sales - credit - bank_transfers
            // Cheques are excluded from this deduction (they are on the submission side).
            $freshCashSalesAmount = round(
                (float) $settlement->items->sum('total_sales_value')
                - (float) $settlement->creditSales->sum('sale_amount')
                - (float) $settlement->bankTransfers->sum('amount'),
                2
            );

            // Update settlement status with gross profit, total COGS, and corrected cash_sales_amount
            $settlement->update([
                'status' => 'posted',
                'posted_at' => now(),
                'journal_entry_id' => $journalEntry ? $journalEntry->id : null,
                'gross_profit' => $totalGrossProfit,
                'total_cogs' => $totalCOGS,
                'cash_sales_amount' => $freshCashSalesAmount,
            ]);

            // The settlement's bank money (online recoveries, bank transfers, slips) is now in the bank ledger:
            // its register lines are linked to this journal so they can be reconciled, never posted again.
            app(SettlementBankRegisterSync::class)->sync($settlement->fresh(), auth()->id());

            // Release the vehicle lock on the linked Goods Issue. The settlement
            // workflow is now complete, so the vehicle is free for the next GI.
            // Use a direct update to avoid re-running GI model events.
            GoodsIssue::whereKey($settlement->goods_issue_id)
                ->update(['active_vehicle_lock' => null]);

            DB::commit();

            return [
                'success' => true,
                'message' => "Sales Settlement {$settlement->settlement_number} posted successfully with batch tracking",
                'data' => $settlement->fresh(),
                'gross_profit' => $totalGrossProfit,
            ];

        } catch (\Exception $e) {
            DB::rollBack();
            Log::error('Failed to post sales settlement: '.$e->getMessage(), [
                'settlement_id' => $settlement->id ?? null,
                'trace' => $e->getTraceAsString(),
            ]);

            return [
                'success' => false,
                'message' => 'Failed to post Sales Settlement: '.$e->getMessage(),
                'data' => null,
            ];
        }
    }

    /**
     * Create comprehensive journal entries for sales settlement
     * Includes: Sales, COGS, Expenses, Returns, Shortages, Bank Transfers, Cheques, Credit Recoveries
     */

    /**
     * Create consolidated journal entries for a sales settlement.
     */
    protected function createSalesJournalEntry(SalesSettlement $settlement)
    {
        try {
            $settlement->load([
                'employee',
                'supplier',
                'items',
                'items.batches',
                'recoveries.customer',
                'recoveries.bankAccount.chartOfAccount',
                'creditSales.customer',
                'cheques.bankAccount.chartOfAccount',
                'bankTransfers.bankAccount.chartOfAccount',
                'expenses.expenseAccount',
                'advanceTaxes',
                'advanceTaxIncomes.customer',
                'bottleSecurities.customer',
                'bankSlips.bankAccount.chartOfAccount',
            ]);

            $accounts = $this->getAccountingAccounts();

            if (! $this->validateRequiredAccounts($accounts)) {
                Log::warning('Required accounts not found for sales journal entry', [
                    'settlement_id' => $settlement->id,
                    'missing_accounts' => $this->getMissingAccounts($accounts),
                ]);

                return null;
            }

            $lines = [];
            $addLine = function (int $accountId, float $debit, float $credit, string $description, int $costCenterId = 4) use (&$lines): void {
                $debit = round($debit, 2);
                $credit = round($credit, 2);

                if ($debit <= 0 && $credit <= 0) {
                    return;
                }

                $lines[] = [
                    'account_id' => $accountId,
                    'debit' => $debit,
                    'credit' => $credit,
                    'description' => $description,
                    'cost_center_id' => $costCenterId,
                ];
            };

            $employeeName = $settlement->employee->name ?? 'Unknown';
            $employeeLabel = $settlement->employee_id
                ? "{$employeeName} (ID: {$settlement->employee_id})"
                : $employeeName;
            $settlementDateFormatted = Carbon::parse($settlement->settlement_date)->format('d M Y');
            $settlementReference = $settlement->settlement_number;

            // 1. Credit Sales
            foreach ($settlement->creditSales as $creditSale) {
                $creditAmount = (float) $creditSale->sale_amount;
                if ($creditAmount <= 0) {
                    continue;
                }

                $customerName = $creditSale->customer?->customer_name ?? 'Customer';
                $invoiceNumber = $creditSale->invoice_number ? "Inv: {$creditSale->invoice_number}" : 'Inv: N/A';
                $creditDescription = "Credit Sales - {$customerName} - {$invoiceNumber} - {$employeeLabel} - {$settlementReference}";

                $addLine(
                    $accounts['debtors']->id,
                    $creditAmount,
                    0,
                    $creditDescription
                );
                $addLine(
                    $accounts['sales']->id,
                    0,
                    $creditAmount,
                    $creditDescription
                );
            }

            // 2. Recoveries Detail
            // Recoveries - cash (Dr Salesman Clearing / Cr Debtors)
            $totalCashRecoveries = $settlement->recoveries
                ->where('payment_method', 'cash')
                ->sum('amount');

            if ($totalCashRecoveries > 0) {
                $addLine(
                    $accounts['salesman_clearing']->id,
                    $totalCashRecoveries,
                    0,
                    "Cash Recovery from Debtor - {$employeeLabel} - {$settlementReference} ({$settlementDateFormatted})"
                );
                $addLine(
                    $accounts['debtors']->id,
                    0,
                    $totalCashRecoveries,
                    "Cash Recovery from Debtor - {$employeeLabel} - {$settlementReference} ({$settlementDateFormatted})"
                );
            }

            // Recoveries - cheque (Dr Cheques in Hand / Cr Debtors)
            $totalChequeRecoveries = $settlement->recoveries
                ->where('payment_method', 'cheque')
                ->sum('amount');

            if ($totalChequeRecoveries > 0) {
                $addLine(
                    $accounts['cheques_in_hand']->id,
                    $totalChequeRecoveries,
                    0,
                    "Cheque Recovery from Debtor - {$employeeLabel} - {$settlementReference} ({$settlementDateFormatted})"
                );
                $addLine(
                    $accounts['debtors']->id,
                    0,
                    $totalChequeRecoveries,
                    "Cheque Recovery from Debtor - {$employeeLabel} - {$settlementReference} ({$settlementDateFormatted})"
                );
            }

            // Recoveries - bank/online (Dr Bank / Cr Debtors)
            $settlement->recoveries
                ->whereNotIn('payment_method', ['cash', 'cheque'])
                ->groupBy('bank_account_id')
                ->each(function ($group) use (&$addLine, $accounts, $employeeLabel, $settlementReference, $settlementDateFormatted): void {
                    $amount = $group->sum('amount');
                    $bankAccount = $group->first()->bankAccount;
                    $bankAccountId = $bankAccount?->chart_of_account_id ?? $accounts['bank_fallback']->id;
                    $bankName = $bankAccount?->bank_name ?? 'Bank (Unallocated)';

                    $addLine(
                        $bankAccountId,
                        $amount,
                        0,
                        "Bank Recovery from Debtor - {$bankName} - {$employeeLabel} - {$settlementReference} ({$settlementDateFormatted})"
                    );
                    $addLine(
                        $accounts['debtors']->id,
                        0,
                        $amount,
                        "Bank Recovery from Debtor - {$bankName} - {$employeeLabel} - {$settlementReference} ({$settlementDateFormatted})"
                    );
                });

            // 3. Cheques Received (Dr Cheques in Hand / Cr Salesman Clearing)
            // Cheques are cash-equivalent instruments collected by the salesman and submitted to the company.
            // They clear the salesman's outstanding balance, not the Sales revenue account.
            $chequeSalesAmount = (float) $settlement->cheques->sum('amount');
            if ($chequeSalesAmount > 0) {
                $addLine(
                    $accounts['cheques_in_hand']->id,
                    $chequeSalesAmount,
                    0,
                    "Cheques Received from Salesman - {$employeeLabel} - {$settlementReference}"
                );
                $addLine(
                    $accounts['salesman_clearing']->id,
                    0,
                    $chequeSalesAmount,
                    "Cheques Received from Salesman - {$employeeLabel} - {$settlementReference}"
                );
            }

            // 4. Bank Transfers
            $settlement->bankTransfers
                ->groupBy('bank_account_id')
                ->each(function ($transfers) use (&$addLine, $accounts, $employeeLabel, $settlementReference): void {
                    $amount = $transfers->sum('amount');
                    $bankAccount = $transfers->first()->bankAccount;
                    $bankAccountId = $bankAccount?->chart_of_account_id ?? $accounts['bank_fallback']->id;
                    $bankName = $bankAccount?->bank_name ?? 'Bank (Unallocated)';

                    $addLine(
                        $bankAccountId,
                        $amount,
                        0,
                        "Bank Transfer Sales - {$bankName} - {$employeeLabel} - {$settlementReference}"
                    );
                    $addLine(
                        $accounts['sales']->id,
                        0,
                        $amount,
                        "Bank Transfer Sales - {$bankName} - {$employeeLabel} - {$settlementReference}"
                    );
                });

            // 5. Cash Sales (Gross)
            // Always recalculate from child records to avoid using a stale stored value.
            // Formula: total_sales - credit - bank_transfers
            // Cheques are on the submission side (like bank slips), not deducted here.
            $cashSalesAmount = round(
                (float) $settlement->items->sum('total_sales_value')
                - (float) $settlement->creditSales->sum('sale_amount')
                - (float) $settlement->bankTransfers->sum('amount'),
                2
            );
            if ($cashSalesAmount > 0) {
                $addLine(
                    $accounts['salesman_clearing']->id,
                    $cashSalesAmount,
                    0,
                    "Gross Cash Sales (Total cash invoices) - {$employeeLabel} - {$settlementReference}"
                );
                $addLine(
                    $accounts['sales']->id,
                    0,
                    $cashSalesAmount,
                    "Gross Cash Sales (Total cash invoices) - {$employeeLabel} - {$settlementReference}"
                );
            }

            // 5a. Credit invoices that exceed the goods sold
            // The expected-cash formula below counts a negative cash-sales amount, so the clearing
            // account needs the matching credit or it keeps the difference forever. Only the
            // advance-tax-income case reaches here (validateSettlementForPosting rejects any other
            // negative amount): the invoice carries the tax, which is also booked as income, so the
            // tax comes out of Sales instead of being counted twice.
            if ($cashSalesAmount < 0) {
                $addLine(
                    $accounts['sales']->id,
                    abs($cashSalesAmount),
                    0,
                    "Invoice amount above goods sold (advance tax income) - {$employeeLabel} - {$settlementReference}"
                );
                $addLine(
                    $accounts['salesman_clearing']->id,
                    0,
                    abs($cashSalesAmount),
                    "Invoice amount above goods sold (advance tax income) - {$employeeLabel} - {$settlementReference}"
                );
            }

            // 5b. Rounding difference: the customer paid a little more than the goods sold (up to the
            // tolerance). The bank/credit line above is booked at what was really received, 5a took the
            // excess back out of Sales, and it now lands in Round Off, so the bank statement matches the
            // GL and Salesman Clearing still nets to zero.
            $roundingAdvanceTaxIncome = $settlement->supplier?->is_advance_tax_income
                ? (float) $settlement->advanceTaxIncomes->sum('tax_amount')
                : 0.0;
            $paymentRounding = SalesSettlement::paymentRounding($cashSalesAmount, $roundingAdvanceTaxIncome);
            if ($paymentRounding > 0) {
                if (! $accounts['round_off']) {
                    throw new \RuntimeException('Round Off account (5271) not found.');
                }

                $roundingDescription = "Rounding difference: payment above goods sold - {$employeeLabel} - {$settlementReference}";
                $addLine($accounts['salesman_clearing']->id, $paymentRounding, 0, $roundingDescription);
                $addLine($accounts['round_off']->id, 0, $paymentRounding, $roundingDescription);
            }

            // 6. Expense Detail
            // Expenses paid from cash (using salesman_clearing)
            // We skip Advance Tax here because it's handled separately below via advanceTaxes relationship
            $advanceTaxAccountId = $accounts['advance_tax']?->id;
            foreach ($settlement->expenses as $expense) {
                if ($expense->amount > 0 && $expense->expense_account_id && $expense->expense_account_id !== $advanceTaxAccountId) {
                    $expenseAccountName = $expense->expenseAccount->account_name ?? 'Expense';
                    $addLine(
                        $expense->expense_account_id,
                        $expense->amount,
                        0,
                        "Expense: {$expenseAccountName} (Paid from salesman cash) - {$employeeLabel} - {$settlementReference}"
                    );
                    $addLine(
                        $accounts['salesman_clearing']->id,
                        0,
                        $expense->amount,
                        "Expense: {$expenseAccountName} (Paid from salesman cash) - {$employeeLabel} - {$settlementReference}"
                    );
                }
            }

            if ($settlement->supplier?->is_advance_tax_income) {
                // Kausar-style advance tax clears the salesman balance as
                // income. Normal suppliers continue through account 1161 below.
                foreach ($settlement->advanceTaxIncomes as $advanceTaxIncome) {
                    if ($advanceTaxIncome->tax_amount <= 0) {
                        continue;
                    }

                    $customerName = $advanceTaxIncome->customer->customer_name ?? 'Customer';
                    $addLine(
                        $accounts['salesman_clearing']->id,
                        $advanceTaxIncome->tax_amount,
                        0,
                        "Advance Tax Income from {$customerName} - {$employeeLabel} - {$settlementReference}"
                    );
                    $addLine(
                        $accounts['excess_income']->id,
                        0,
                        $advanceTaxIncome->tax_amount,
                        "Advance Tax Income from {$customerName} - {$employeeLabel} - {$settlementReference}"
                    );
                }
            } else {
                // Advance tax collected (using salesman_clearing)
                foreach ($settlement->advanceTaxes as $advanceTax) {
                    if ($advanceTax->tax_amount <= 0) {
                        continue;
                    }

                    $customerName = $advanceTax->customer->customer_name ?? 'Customer';
                    $addLine(
                        $accounts['advance_tax']->id,
                        $advanceTax->tax_amount,
                        0,
                        "Advance Tax Collected from {$customerName} - {$employeeLabel} - {$settlementReference}"
                    );
                    $addLine(
                        $accounts['salesman_clearing']->id,
                        0,
                        $advanceTax->tax_amount,
                        "Advance Tax Collected from {$customerName} - {$employeeLabel} - {$settlementReference}"
                    );
                }
            }

            // 6b. Empty bottle security (Nestle 19L). The customer's security is the supplier's money, not a
            // sale and not income: received  Dr Salesman Clearing / Cr 2160 Empty Bottle Security Payable,
            // refunded Dr 2160 / Cr Salesman Clearing. The month-end BS ledger entry clears 2160 to Creditors.
            foreach ($settlement->bottleSecurities as $bottleSecurity) {
                if ((float) $bottleSecurity->amount <= 0) {
                    continue;
                }

                $customerName = $bottleSecurity->customer?->customer_name ?? 'Walk-in';
                $bottleLabel = "{$bottleSecurity->bottles} x ".number_format((float) $bottleSecurity->rate, 2);

                if ($bottleSecurity->isRefund()) {
                    $description = "Empty Bottle Security Refunded ({$bottleLabel}) to {$customerName} - {$employeeLabel} - {$settlementReference}";
                    $addLine($accounts['bottle_security_payable']->id, (float) $bottleSecurity->amount, 0, $description);
                    $addLine($accounts['salesman_clearing']->id, 0, (float) $bottleSecurity->amount, $description);
                } else {
                    $description = "Empty Bottle Security Received ({$bottleLabel}) from {$customerName} - {$employeeLabel} - {$settlementReference}";
                    $addLine($accounts['salesman_clearing']->id, (float) $bottleSecurity->amount, 0, $description);
                    $addLine($accounts['bottle_security_payable']->id, 0, (float) $bottleSecurity->amount, $description);
                }
            }

            // 7. Cash Shortage / Excess Adjustment
            // This ensures the Salesman Clearing Account (1123) matches the actual physical cash submitted
            // For flagged suppliers, advance tax income increases expected
            // cash while the 1161 UI row is excluded from persisted expenses.
            // Bottle security received (less refunded) is cash the salesman holds for the supplier.
            $advanceTaxIncomeTotal = $settlement->supplier?->is_advance_tax_income
                ? (float) $settlement->advanceTaxIncomes->sum('tax_amount')
                : 0.0;
            $bottleSecurityNet = $settlement->netBottleSecurity();
            $expectedClearingBalance = $cashSalesAmount + $paymentRounding + $totalCashRecoveries + $advanceTaxIncomeTotal + $bottleSecurityNet - $settlement->expenses->sum('amount');
            $actualPhysicalCash = (float) $settlement->cash_collected;
            $bankSlipsTotal = $settlement->bankSlips->sum('amount');

            // Total handed over by salesman = Physical Cash + Cheques + Bank Slips
            // Cheques are cash equivalents collected by the salesman.
            $chequeAmountPosted = (float) $settlement->cheques->sum('amount');
            $totalSubmitted = $actualPhysicalCash + $bankSlipsTotal + $chequeAmountPosted;

            $cashDifference = round($totalSubmitted - $expectedClearingBalance, 2);

            if ($cashDifference < 0) {
                // Shortage: Dr Write Off / Expense, Cr Salesman Clearing
                $addLine(
                    $accounts['misc_expense']->id,
                    abs($cashDifference),
                    0,
                    "Cash Shortage (Expected: {$expectedClearingBalance}, Actual: {$totalSubmitted}) - {$employeeLabel} - {$settlementReference}"
                );
                $addLine(
                    $accounts['salesman_clearing']->id,
                    0,
                    abs($cashDifference),
                    "Cash Shortage Adjustment - {$employeeLabel} - {$settlementReference}"
                );
            } elseif ($cashDifference > 0) {
                // Excess: Dr Salesman Clearing, Cr Settlement Excess Income (4250)
                $excessDescription = "Cash Excess (Expected: {$expectedClearingBalance}, Actual: {$totalSubmitted}) - {$employeeLabel} - {$settlementReference}";
                $addLine(
                    $accounts['salesman_clearing']->id,
                    $cashDifference,
                    0,
                    $excessDescription
                );
                $addLine(
                    $accounts['excess_income']->id,
                    0,
                    $cashDifference,
                    "Cash Excess Adjustment - {$employeeLabel} - {$settlementReference}"
                );
                $settlement->excessAmounts()->create([
                    'amount' => $cashDifference,
                    'description' => $excessDescription,
                ]);
            }

            // 8. Final Cash Deposit (Transfer from Clearing to Main Cash)
            // After adjustments, the balance in 1123 is exactly the physical cash collected.
            // We now move it to the main Cash Account (1121).
            if ($actualPhysicalCash > 0) {
                $addLine(
                    $accounts['cash']->id,
                    $actualPhysicalCash,
                    0,
                    "Final Cash Deposit (Physical cash submitted) - {$employeeLabel} - {$settlementReference}"
                );
                $addLine(
                    $accounts['salesman_clearing']->id,
                    0,
                    $actualPhysicalCash,
                    "Final Cash Deposit (Physical cash submitted) - {$employeeLabel} - {$settlementReference}"
                );
            }

            // 8a. Bank Slips / Deposits (Cash deposited directly to bank by salesman)
            // Treated as transfer from Salesman Clearing to Bank
            $settlement->bankSlips
                ->groupBy('bank_account_id')
                ->each(function ($slips) use (&$addLine, $accounts, $employeeLabel, $settlementReference): void {
                    $amount = $slips->sum('amount');
                    $bankAccount = $slips->first()->bankAccount;
                    $bankAccountId = $bankAccount?->chart_of_account_id ?? $accounts['bank_fallback']->id;
                    $bankName = $bankAccount?->bank_name ?? 'Bank (Unallocated)';

                    $addLine(
                        $bankAccountId,
                        $amount,
                        0,
                        "Bank Deposit (Slip) - {$bankName} - {$employeeLabel} - {$settlementReference}"
                    );
                    $addLine(
                        $accounts['salesman_clearing']->id,
                        0,
                        $amount,
                        "Bank Deposit (Slip) - {$bankName} - {$employeeLabel} - {$settlementReference}"
                    );
                });

            // 9. COGS (Moved to end)
            $totalCogsForGl = $settlement->items->reduce(function ($carry, $item) {
                $itemCogsValue = $item->batches->sum(function ($batch) {
                    return (float) $batch->quantity_sold * (float) $batch->unit_cost;
                });

                if ($itemCogsValue <= 0 && $item->quantity_sold > 0) {
                    $itemCogsValue = (float) $item->quantity_sold * (float) $item->unit_cost;
                }

                return $carry + $itemCogsValue;
            }, 0);

            if ($totalCogsForGl > 0) {
                $addLine(
                    $accounts['cogs']->id,
                    $totalCogsForGl,
                    0,
                    "Cost of Goods Sold (Inventory consumed) - {$employeeLabel} - {$settlementReference}"
                );
                $addLine(
                    $accounts['inventory']->id,
                    0,
                    $totalCogsForGl,
                    "Van Stock Reduction - Goods Sold ({$settlementReference})",
                    6
                );
            }

            // 10. Returns (Moved to end)
            $totalReturnValue = $settlement->items->reduce(function ($carry, $item) {
                $itemReturnValue = $item->batches->sum(function ($batch) {
                    return (float) $batch->quantity_returned * (float) $batch->unit_cost;
                });

                if ($itemReturnValue <= 0 && $item->quantity_returned > 0) {
                    $itemReturnValue = (float) $item->quantity_returned * (float) $item->unit_cost;
                }

                return $carry + $itemReturnValue;
            }, 0);

            if ($totalReturnValue > 0) {
                $addLine(
                    $accounts['stock_in_hand']->id,
                    $totalReturnValue,
                    0,
                    "Goods Returned to Warehouse (Inventory transfer) - {$employeeLabel} - {$settlementReference}",
                    6
                );
                $addLine(
                    $accounts['inventory']->id,
                    0,
                    $totalReturnValue,
                    "Van Stock Reduction - Returns ({$settlementReference})",
                    6
                );
            }

            // 11. Inventory Shortages (Moved to end)
            $totalShortageValue = $settlement->items->reduce(function ($carry, $item) {
                $itemShortageValue = $item->batches->sum(function ($batch) {
                    return (float) $batch->quantity_shortage * (float) $batch->unit_cost;
                });

                if ($itemShortageValue <= 0 && $item->quantity_shortage > 0) {
                    $itemShortageValue = (float) $item->quantity_shortage * (float) $item->unit_cost;
                }

                return $carry + $itemShortageValue;
            }, 0);

            if ($totalShortageValue > 0) {
                if (! $accounts['misc_expense']) {
                    throw new \Exception('Inventory Shortage account (5213) not found.');
                }

                $addLine(
                    $accounts['misc_expense']->id,
                    $totalShortageValue,
                    0,
                    "Inventory Shortage/Loss (Van stock discrepancy) - {$employeeLabel} - {$settlementReference}"
                );
                $addLine(
                    $accounts['inventory']->id,
                    0,
                    $totalShortageValue,
                    "Van Stock Reduction - Shortage ({$settlementReference})",
                    6
                );
            }

            // Invariant: Salesman Clearing (1123) MUST net to zero on every settlement.
            // It is a *clearing* account — every cash that flows in must be matched by a flow
            // out (cheques, expenses, deposits, slips, etc.). A non-zero balance on this account
            // for a single settlement always indicates a code path mistake, and was the root
            // cause of the SETTLE-2026-0086 incident where a negative cash-sales formula caused
            // the cash-sales DR line to be silently skipped.
            $clearingAccountId = $accounts['salesman_clearing']->id;
            $clearingDr = 0.0;
            $clearingCr = 0.0;
            foreach ($lines as $line) {
                if (($line['account_id'] ?? null) === $clearingAccountId) {
                    $clearingDr += (float) ($line['debit'] ?? 0);
                    $clearingCr += (float) ($line['credit'] ?? 0);
                }
            }
            $clearingNet = round($clearingDr - $clearingCr, 2);
            if (abs($clearingNet) > 0.01) {
                throw new \RuntimeException(
                    "Settlement {$settlementReference} would post with an unbalanced Salesman Clearing Account: ".
                    "Dr {$clearingDr} / Cr {$clearingCr} (net {$clearingNet}). ".
                    'This is a code-path bug — refusing to post to keep the GL trial balance honest.'
                );
            }

            $journalEntryData = [
                'entry_date' => $settlement->settlement_date,
                'reference' => $settlement->settlement_number,
                'description' => "Consolidated Sales Settlement - {$employeeLabel} - {$settlementDateFormatted}",
                'reference_type' => 'App\\Models\\SalesSettlement',
                'reference_id' => $settlement->id,
                'lines' => $lines,
                'auto_post' => true,
            ];

            $accountingService = app(AccountingService::class);
            $result = $accountingService->createJournalEntry($journalEntryData);

            if ($result['success']) {
                return $result['data'];
            }

            return null;
        } catch (\Exception $e) {
            Log::error('Exception creating consolidated sales journal entry', [
                'settlement_id' => $settlement->id ?? null,
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);

            return null;
        }
    }

    /**
     * Get all required accounting accounts
     */
    protected function getAccountingAccounts(): array
    {
        return [
            // Cash & equivalents
            'cash' => ChartOfAccount::where('account_code', '1121')->first(),
            'cheques_in_hand' => ChartOfAccount::where('account_code', '1122')->first(),
            'salesman_clearing' => ChartOfAccount::where('account_code', '1123')->first(),
            'bank_fallback' => ChartOfAccount::where('account_code', '1171')->first(),
            'debtors' => ChartOfAccount::where('account_code', '1111')->first(),
            'earnest_money' => ChartOfAccount::where('account_code', '1141')->first(),
            'advance_tax' => ChartOfAccount::where('account_code', '1161')->first(),
            'stock_in_hand' => ChartOfAccount::where('account_code', '1151')->first(),
            'inventory' => ChartOfAccount::where('account_code', '1155')->first(),
            'sales' => ChartOfAccount::where('account_code', '4110')->first(),
            'cogs' => ChartOfAccount::where('account_code', '5111')->first(),
            'toll_tax' => ChartOfAccount::where('account_code', '5272')->first(),
            'amr_powder' => ChartOfAccount::where('account_code', '5252')->first(),
            'amr_liquid' => ChartOfAccount::where('account_code', '5262')->first(),
            'scheme' => ChartOfAccount::where('account_code', '5292')->first(),
            'food_salesman_loader' => ChartOfAccount::where('account_code', '5282')->first(),
            'percentage' => ChartOfAccount::where('account_code', '5223')->first(),
            'misc_expense' => ChartOfAccount::where('account_code', '5213')->first(),
            'round_off' => ChartOfAccount::where('account_code', '5271')->first(),
            'excess_income' => ChartOfAccount::where('account_code', '4250')->first(),
            'bottle_security_payable' => ChartOfAccount::where('account_code', LedgerRegisterService::BOTTLE_SECURITY_PAYABLE_CODE)->first(),
        ];
    }

    /**
     * Validate that required accounts exist
     */
    protected function validateRequiredAccounts(array $accounts): bool
    {
        $required = ['cash', 'debtors', 'stock_in_hand', 'inventory', 'sales', 'cogs', 'salesman_clearing'];
        foreach ($required as $key) {
            if (! isset($accounts[$key]) || ! $accounts[$key]) {
                return false;
            }
        }

        return true;
    }

    /**
     * Get list of missing accounts for logging
     */
    protected function getMissingAccounts(array $accounts): array
    {
        $missing = [];
        foreach ($accounts as $key => $account) {
            if (! $account) {
                $missing[] = $key;
            }
        }

        return $missing;
    }

    /**
     * Validate a settlement's financial and quantity integrity before posting.
     *
     * Checks:
     *   1. Short/Excess >= 0 (physical cash + bank slips must cover expected clearing balance)
     *   2. Per-item: quantity_sold + quantity_returned + quantity_shortage <= quantity_issued
     *
     * @throws \RuntimeException with a descriptive message if any check fails.
     */
    private function validateSettlementForPosting(SalesSettlement $settlement): void
    {
        $settlement->loadMissing([
            'creditSales',
            'cheques',
            'bankTransfers',
            'bankSlips',
            'expenses.expenseAccount',
            'recoveries',
            'cashDenominations',
            'supplier',
            'advanceTaxIncomes',
            'bottleSecurities',
        ]);

        // Recalculate cash_sales_amount from child records (never trust the stored value)
        $totalSalesAmount = (float) $settlement->items->sum('total_sales_value');
        $creditSalesAmount = (float) $settlement->creditSales->sum('sale_amount');
        $chequeAmount = (float) $settlement->cheques->sum('amount');
        $bankTransferAmount = (float) $settlement->bankTransfers->sum('amount');
        $cashSalesAmount = round($totalSalesAmount - $creditSalesAmount - $bankTransferAmount, 2);

        // 1. Short/Excess must be >= 0 (salesman must not have a cash shortage)
        $totalCashRecoveries = (float) $settlement->recoveries
            ->where('payment_method', 'cash')
            ->sum('amount');
        $totalExpenses = (float) $settlement->expenses->sum('amount');

        // Posting validation must mirror the page calculation exactly, or a
        // draft that balances on screen could fail at posting time.
        $advanceTaxIncomeTotal = $settlement->supplier?->is_advance_tax_income
            ? (float) $settlement->advanceTaxIncomes->sum('tax_amount')
            : 0.0;
        $denomRecord = $settlement->cashDenominations->first();
        $actualPhysicalCash = $denomRecord
            ? (float) $denomRecord->total_amount
            : (float) $settlement->cash_collected;
        $bankSlipsTotal = (float) $settlement->bankSlips->sum('amount');

        // A small payment excess over the goods sold is a rounding difference booked to Round Off, so it is
        // not part of the cash the salesman is expected to hand over.
        $paymentRounding = SalesSettlement::paymentRounding($cashSalesAmount, $advanceTaxIncomeTotal);
        // Empty bottle security received (less refunded) is cash the salesman holds for the supplier.
        $bottleSecurityNet = $settlement->netBottleSecurity();
        if ($settlement->bottleSecurities->isNotEmpty() && ! ChartOfAccount::where('account_code', LedgerRegisterService::BOTTLE_SECURITY_PAYABLE_CODE)->exists()) {
            throw new \RuntimeException('Cannot post: the Empty Bottle Security Payable account ('.LedgerRegisterService::BOTTLE_SECURITY_PAYABLE_CODE.') is missing. Run php artisan migrate.');
        }
        $expectedClearingBalance = $cashSalesAmount + $paymentRounding + $totalCashRecoveries + $advanceTaxIncomeTotal + $bottleSecurityNet - $totalExpenses;
        // Cheques are cash-equivalents submitted by the salesman, included on the submission side
        $totalSubmitted = $actualPhysicalCash + $bankSlipsTotal + $chequeAmount;
        $shortExcess = round($totalSubmitted - $expectedClearingBalance, 2);

        // 0. Credit sales and bank transfers must not exceed what the items sold for. A negative
        // cash-sales amount is only legitimate when it is the advance tax income carried on the
        // invoices of a flagged supplier; anything else leaves Salesman Clearing (1123) with a balance.
        $cashSalesExcess = round(abs(min($cashSalesAmount, 0.0)) - $advanceTaxIncomeTotal, 2);
        if ($paymentRounding > 0 && ! ChartOfAccount::where('account_code', '5271')->exists()) {
            throw new \RuntimeException('Cannot post: the Round Off account (5271) is missing, so the rounding difference of '.number_format($paymentRounding, 2).' cannot be booked.');
        }
        if ($cashSalesAmount < 0 && $cashSalesExcess > SalesSettlement::ROUNDING_TOLERANCE) {
            throw new \RuntimeException(
                'Cannot post: credit sales and bank transfers exceed the value of the goods sold by '.number_format($cashSalesExcess, 2).
                ' (more than the Rs '.number_format(SalesSettlement::ROUNDING_TOLERANCE, 2).' rounding allowance)'.
                ' (total sales '.number_format($totalSalesAmount, 2).', credit sales '.number_format($creditSalesAmount, 2).
                ', bank transfers '.number_format($bankTransferAmount, 2).'). Correct the invoice amounts before posting.'
            );
        }

        if ($shortExcess < 0) {
            $shortfall = number_format(abs($shortExcess), 2);
            throw new \RuntimeException(
                "Cannot post: cash shortage of {$shortfall}. Physical cash and bank slips submitted are less than the expected clearing balance. Collect the outstanding amount before posting."
            );
        }

        // 2. COGS accounts (511x) must not appear as manual expenses (they are auto-posted via inventory)
        foreach ($settlement->expenses as $expense) {
            $accountCode = (string) ($expense->expenseAccount?->account_code ?? '');
            if (str_starts_with($accountCode, '511')) {
                $accountName = $expense->expenseAccount?->account_name ?? "Account ID {$expense->expense_account_id}";
                throw new \RuntimeException(
                    "Cannot post: expense entry uses COGS account '{$accountName}' ({$accountCode}). COGS is posted automatically via inventory and must not be entered as a manual expense."
                );
            }
        }

        // 3. Every line of the goods issue is settled, once, at the quantity issued on it: a line added
        // with Add More Items after the settlement page was opened would otherwise stay on the van.
        $goodsIssue = GoodsIssue::findOrFail($settlement->goods_issue_id);
        $mismatch = $goodsIssue->settlementLinesMismatch($settlement->items->map(fn ($item) => [
            'goods_issue_item_id' => $item->goods_issue_item_id,
            'quantity_issued' => $item->quantity_issued,
        ]));

        if ($mismatch !== null) {
            throw new \RuntimeException('Cannot post: '.$mismatch);
        }

        // 4. Per-item quantity integrity: B/F Out must be exactly 0
        // B/F In  = van stock already on hand before this goods issue (from prior unsettled GIs)
        // Total Available = B/F In + Quantity Issued
        // B/F Out = Total Available - Sold - Returned - Shortage (must equal 0)
        foreach ($settlement->items as $item) {
            $productName = $item->product?->product_name ?? "Product ID {$item->product_id}";

            // Locate the ledger entry for this GI transfer-in to calculate B/F In
            $giEntry = InventoryLedgerEntry::where('goods_issue_id', $settlement->goods_issue_id)
                ->where('product_id', $item->product_id)
                ->where('vehicle_id', $settlement->vehicle_id)
                ->where('transaction_type', InventoryLedgerEntry::TYPE_TRANSFER_IN)
                ->first();

            $bfIn = 0.0;
            if ($giEntry) {
                // Stock physically on van before this GI was issued (historical snapshot)
                $preGiStock = (float) InventoryLedgerEntry::where('product_id', $item->product_id)
                    ->where('vehicle_id', $settlement->vehicle_id)
                    ->where('id', '<', $giEntry->id)
                    ->sum(DB::raw('debit_qty - credit_qty'));

                // Of that pre-GI stock, how much has already been settled by OTHER settlements
                // posted after this GI (those credits reduce the effective B/F for this settlement)
                $alreadySettledByOthers = (float) InventoryLedgerEntry::where('product_id', $item->product_id)
                    ->where('vehicle_id', $settlement->vehicle_id)
                    ->where('id', '>', $giEntry->id)
                    ->whereNotNull('sales_settlement_id')
                    ->where('sales_settlement_id', '!=', $settlement->id)
                    ->sum('credit_qty');

                $bfIn = max(0.0, $preGiStock - $alreadySettledByOthers);
            }

            $issuedQty = round((float) $item->quantity_issued, 4);
            $totalAvailable = round($bfIn + $issuedQty, 4);
            $totalAccounted = round(
                (float) $item->quantity_sold + (float) $item->quantity_returned + (float) $item->quantity_shortage,
                4
            );
            $bfOut = round($totalAvailable - $totalAccounted, 4);

            if ($totalAccounted > $totalAvailable) {
                throw new \RuntimeException(
                    "Cannot post: for '{$productName}', quantities sold + returned + shortage = {$totalAccounted} exceeds total available {$totalAvailable} (Issued: {$issuedQty} + B/F In: {$bfIn})."
                );
            }

            if (abs($bfOut) > 0.001) {
                throw new \RuntimeException(
                    "Cannot post: for '{$productName}', B/F Out is {$bfOut}. All stock must be fully accounted for (sold + returned + shortage must equal issued + B/F In = {$totalAvailable})."
                );
            }
        }

        // Returns only go back to the warehouse through the batch rows: a line with returns but no usable batch row
        // would still come off the van while the returned goods never reach warehouse stock or the stock ledger.
        foreach ($settlement->items as $item) {
            if ((float) $item->quantity_returned <= 0) {
                continue;
            }

            $usableBatches = $item->batches->filter(fn ($itemBatch) => $itemBatch->stockBatch !== null);
            $orphanReturnedQuantity = (float) $item->batches
                ->filter(fn ($itemBatch) => $itemBatch->stockBatch === null)
                ->sum('quantity_returned');

            // When every batch row is zero, posting puts the line's quantities on its first batch (the fallback);
            // otherwise the usable rows must carry all of the line's returns.
            $batchRowsAreEmpty = $item->batches->sum(fn ($itemBatch) => (float) $itemBatch->quantity_sold + (float) $itemBatch->quantity_returned + (float) $itemBatch->quantity_shortage) == 0;
            $usableReturnedQuantity = (float) $usableBatches->sum('quantity_returned');
            $returnsMissing = ! $batchRowsAreEmpty && abs($usableReturnedQuantity - (float) $item->quantity_returned) > 0.001;

            if ($usableBatches->isEmpty() || $orphanReturnedQuantity > 0 || $returnsMissing) {
                throw new \Exception("{$this->productName($item->product_id)} has returned quantities but no matching stock batch rows, so the returns would not reach the warehouse. Open the settlement, save it again so its batches are rebuilt, then post.");
            }
        }
    }
}
