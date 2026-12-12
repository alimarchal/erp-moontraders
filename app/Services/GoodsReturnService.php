<?php

namespace App\Services;

use App\Models\Customer;
use App\Models\Employee;
use App\Models\Product;
use App\Models\StockAdjustment;
use App\Models\StockBatch;
use App\Models\User;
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
        $data = $this->validate($data, $user);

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
     * What one unit of a batch is carried at in a warehouse; the batch's own cost when that warehouse holds none of it.
     */
    public static function unitCost(int $stockBatchId, int $warehouseId): float
    {
        $cost = DB::table('current_stock_by_batch')->where('stock_batch_id', $stockBatchId)->where('warehouse_id', $warehouseId)->value('unit_cost');

        return (float) ($cost ?? StockBatch::whereKey($stockBatchId)->value('unit_cost'));
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed> the validated data, plus the built lines and the sale value
     *
     * @throws ValidationException
     */
    private function validate(array $data, User $user): array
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
