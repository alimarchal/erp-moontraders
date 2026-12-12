<?php

namespace App\Services;

use App\Models\Customer;
use App\Models\Employee;
use App\Models\Product;
use App\Models\StockAdjustment;
use App\Models\StockBatch;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Goods taken back from a shop that did not pay for them.
 *
 * Builds a draft stock adjustment of type goods_return: each line adds the quantity back into the chosen
 * warehouse at the batch's cost, and carries the rate the shop is credited at. Posting it
 * (StockAdjustmentService::postAdjustment) moves the stock, writes the journal and credits the shop.
 */
class GoodsReturnService
{
    /** Balances are kept to the paisa; anything smaller is rounding noise. */
    public const TOLERANCE = 0.005;

    public function __construct(private StockAdjustmentService $adjustments, private CustomerBalanceTransferService $balances) {}

    /**
     * @param  array{adjustment_date: string, warehouse_id: int, customer_id: int, employee_id: int, reason: string, notes?: string|null, items: array<int, array{product_id: int, stock_batch_id: int, quantity: float|string, rate: float|string}>}  $data
     *
     * @throws ValidationException when a field is wrong, the user may not use the salesman or product, or the goods are worth more than the shop owes
     */
    public function draft(array $data, User $user): StockAdjustment
    {
        $data = $this->check($data, $user);

        return DB::transaction(function () use ($data, $user) {
            $adjustment = $this->adjustments->createAdjustmentRecord([
                'adjustment_date' => $data['adjustment_date'],
                'warehouse_id' => $data['warehouse_id'],
                'adjustment_type' => 'goods_return',
                'reason' => $data['reason'],
                'notes' => $data['notes'] ?? null,
                'status' => 'draft',
            ]);

            $adjustment->update([
                'customer_id' => $data['customer_id'],
                'employee_id' => $data['employee_id'],
                'sale_value' => $data['sale_value'],
                'created_by' => $user->id,
            ]);

            foreach ($data['lines'] as $line) {
                $adjustment->items()->create($line);
            }

            return $adjustment->fresh('items');
        });
    }

    /**
     * Replace a draft goods return's details and lines, checked exactly as a new one.
     *
     * @param  array<string, mixed>  $data  same shape as draft()
     *
     * @throws ValidationException
     */
    public function update(StockAdjustment $adjustment, array $data, User $user): StockAdjustment
    {
        if (! $adjustment->isGoodsReturn() || ! $adjustment->isDraft()) {
            throw ValidationException::withMessages(['items' => 'Only a draft goods return can be changed.']);
        }

        $data = $this->check($data, $user);

        return DB::transaction(function () use ($adjustment, $data, $user) {
            $adjustment->update([
                'adjustment_date' => $data['adjustment_date'],
                'warehouse_id' => $data['warehouse_id'],
                'customer_id' => $data['customer_id'],
                'employee_id' => $data['employee_id'],
                'reason' => $data['reason'],
                'notes' => $data['notes'] ?? null,
                'sale_value' => $data['sale_value'],
                'updated_by' => $user->id,
            ]);

            $adjustment->items()->delete();

            foreach ($data['lines'] as $line) {
                $adjustment->items()->create($line);
            }

            return $adjustment->fresh('items');
        });
    }

    /**
     * Products the salesman sells: their company's, or every product for a salesman with no company.
     *
     * @return Collection<int, array{id: int, label: string, uom_id: int|null}>
     */
    public function productsFor(Employee $employee): Collection
    {
        return Product::query()
            ->when($employee->supplier_id, fn ($query) => $query->where('supplier_id', $employee->supplier_id))
            ->orderBy('product_name')
            ->get(['id', 'product_code', 'product_name', 'uom_id'])
            ->map(fn (Product $product) => ['id' => $product->id, 'label' => "{$product->product_code} — {$product->product_name}", 'uom_id' => $product->uom_id])
            ->values();
    }

    /**
     * Every batch of a product, newest first, with what the warehouse holds of it: goods come back from the
     * market, so a batch the warehouse has run out of (or never held) can still be returned into it.
     *
     * @return Collection<int, array{id: int, batch_code: string, expiry_date: string|null, selling_price: float, unit_cost: float, quantity: float, status: string|null}>
     */
    public function batchesFor(Product $product, int $warehouseId): Collection
    {
        $onHand = DB::table('current_stock_by_batch')->where('product_id', $product->id)->where('warehouse_id', $warehouseId)
            ->groupBy('stock_batch_id')->selectRaw('stock_batch_id, SUM(quantity_on_hand) as quantity')->pluck('quantity', 'stock_batch_id');

        return StockBatch::query()
            ->where('product_id', $product->id)
            ->where('is_promotional', false)
            ->orderByDesc('id')
            ->get(['id', 'batch_code', 'expiry_date', 'selling_price', 'unit_cost', 'status'])
            ->map(fn (StockBatch $batch) => [
                'id' => $batch->id,
                'batch_code' => $batch->batch_code,
                'expiry_date' => $batch->expiry_date?->toDateString(),
                'selling_price' => (float) $batch->selling_price,
                'unit_cost' => self::unitCost($batch->id, $warehouseId),
                'quantity' => (float) ($onHand[$batch->id] ?? 0),
                'status' => $batch->status,
            ])->values();
    }

    /**
     * What one unit of a batch is carried at in a warehouse; the batch's own cost when that warehouse holds none of it.
     */
    public static function unitCost(int $stockBatchId, int $warehouseId): float
    {
        $cost = DB::table('current_stock_by_batch')->where('stock_batch_id', $stockBatchId)->where('warehouse_id', $warehouseId)->value('unit_cost');

        return (float) ($cost ?? StockBatch::whereKey($stockBatchId)->value('unit_cost'));
    }

    /**
     * Check a goods return without saving it (the ticket checks this when raised, and draft() again on approval).
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed> the validated data, plus the built lines and the sale value
     *
     * @throws ValidationException
     */
    public function check(array $data, User $user): array
    {
        $supplierId = (! $user->isTicketAdmin() && $user->supplier_id) ? (int) $user->supplier_id : null;

        $data = Validator::make($data, [
            'adjustment_date' => ['required', 'date', 'before_or_equal:today'],
            'warehouse_id' => ['required', Rule::exists('warehouses', 'id')->where('disabled', false)],
            'customer_id' => ['required', 'integer', 'exists:customers,id'],
            'employee_id' => ['required', 'integer', 'exists:employees,id'],
            'reason' => ['required', 'string', 'max:1000'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.product_id' => ['required', 'integer', Rule::exists('products', 'id')->whereNull('deleted_at')->when($supplierId !== null, fn ($rule) => $rule->where('supplier_id', $supplierId))],
            'items.*.stock_batch_id' => ['required', 'integer', 'distinct', 'exists:stock_batches,id'],
            'items.*.quantity' => ['required', 'numeric', 'gt:0', 'max:9999999'],
            'items.*.rate' => ['required', 'numeric', 'min:0', 'max:99999999'],
        ], [], ['employee_id' => 'salesman', 'customer_id' => 'shop'])->validate();

        $errors = [];
        $employee = Employee::findOrFail($data['employee_id']);

        if ($supplierId !== null && (int) $employee->supplier_id !== $supplierId) {
            $errors['employee_id'] = "You can only use salesmen of your own company ({$employee->name} is not).";
        }

        $lines = [];
        $saleValue = 0.0;

        foreach (array_values($data['items']) as $index => $item) {
            $batch = StockBatch::findOrFail($item['stock_batch_id']);

            if ((int) $batch->product_id !== (int) $item['product_id']) {
                $errors["items.{$index}.stock_batch_id"] = "Batch {$batch->batch_code} is not a batch of this product.";

                continue;
            }

            $quantity = round((float) $item['quantity'], 3);
            $rate = round((float) $item['rate'], 2);
            $cost = self::unitCost($batch->id, (int) $data['warehouse_id']);
            $onHand = (float) DB::table('current_stock_by_batch')->where('stock_batch_id', $batch->id)->where('warehouse_id', $data['warehouse_id'])->sum('quantity_on_hand');

            $lines[] = [
                'product_id' => (int) $item['product_id'],
                'stock_batch_id' => $batch->id,
                'system_quantity' => $onHand,
                'actual_quantity' => $onHand + $quantity,
                'adjustment_quantity' => $quantity,
                'unit_cost' => $cost,
                'adjustment_value' => round($quantity * $cost, 2),
                'sale_rate' => $rate,
                'uom_id' => Product::whereKey($item['product_id'])->value('uom_id'),
            ];
            $saleValue += round($quantity * $rate, 2);
        }

        if ($errors === []) {
            $balance = $this->balances->balance((int) $data['customer_id'], $employee->id);

            if ($saleValue - $balance > self::TOLERANCE) {
                $shop = Customer::whereKey($data['customer_id'])->value('customer_name');
                $errors['items'] = 'The goods are worth Rs '.number_format($saleValue, 2)." but {$shop} owes only Rs ".number_format($balance, 2)." on {$employee->name}'s account.";
            }
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        return $data + ['lines' => $lines, 'sale_value' => round($saleValue, 2)];
    }
}
