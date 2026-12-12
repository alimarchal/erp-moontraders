<?php

namespace App\Http\Controllers;

use App\Models\Employee;
use App\Models\Product;
use App\Models\StockAdjustment;
use App\Models\Warehouse;
use App\Services\CustomerBalanceTransferService;
use App\Services\GoodsReturnService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\View\View;

/**
 * Stock Adjustments › "Goods taken back from shop": a draft goods_return adjustment, posted like any
 * other adjustment. The JSON lists also feed the "Goods Taken Back from Shop" ticket form.
 */
class GoodsReturnController extends Controller implements HasMiddleware
{
    public function __construct(private GoodsReturnService $returns, private CustomerBalanceTransferService $balances) {}

    public static function middleware(): array
    {
        return [
            new Middleware('permission:stock-adjustment-create', only: ['create', 'store']),
            new Middleware('permission:stock-adjustment-edit', only: ['edit', 'update']),
            new Middleware('permission:stock-adjustment-create|ticket-create', only: ['shops', 'products', 'batches']),
        ];
    }

    public function create(Request $request): View
    {
        return view('stock-adjustments.goods-return', $this->formData($request) + ['adjustment' => null]);
    }

    public function store(Request $request): RedirectResponse
    {
        $adjustment = $this->returns->draft($request->all(), $request->user());

        return redirect()->route('stock-adjustments.show', $adjustment)
            ->with('success', "Goods return {$adjustment->adjustment_number} saved as a draft. Post it to bring the stock back and credit the shop.");
    }

    public function edit(Request $request, StockAdjustment $stockAdjustment): View|RedirectResponse
    {
        if (! $stockAdjustment->isGoodsReturn() || ! $stockAdjustment->isDraft()) {
            return redirect()->route('stock-adjustments.show', $stockAdjustment)->with('error', 'Only a draft goods return can be edited.');
        }

        $this->balances->assertEmployeesAllowed($request->user(), (int) $stockAdjustment->employee_id);
        $stockAdjustment->load('items.stockBatch');

        return view('stock-adjustments.goods-return', $this->formData($request) + ['adjustment' => $stockAdjustment]);
    }

    public function update(Request $request, StockAdjustment $stockAdjustment): RedirectResponse
    {
        $this->balances->assertEmployeesAllowed($request->user(), (int) $stockAdjustment->employee_id);
        $this->returns->update($stockAdjustment, $request->all(), $request->user());

        return redirect()->route('stock-adjustments.show', $stockAdjustment)->with('success', 'Goods return updated.');
    }

    /**
     * Shops that owe something on this salesman's account.
     */
    public function shops(Request $request, Employee $employee): JsonResponse
    {
        $this->balances->assertEmployeesAllowed($request->user(), $employee->id);

        return response()->json($this->balances->shopsWithBalance($employee->id)->filter(fn (array $shop) => $shop['balance'] > 0)->values());
    }

    public function products(Request $request, Employee $employee): JsonResponse
    {
        $this->balances->assertEmployeesAllowed($request->user(), $employee->id);

        return response()->json($this->returns->productsFor($employee));
    }

    public function batches(Request $request, Product $product): JsonResponse
    {
        $user = $request->user();
        abort_if(! $user->isTicketAdmin() && $user->supplier_id && (int) $product->supplier_id !== (int) $user->supplier_id, 403);
        $warehouseId = (int) $request->validate(['warehouse_id' => ['required', 'integer']])['warehouse_id'];

        return response()->json($this->returns->batchesFor($product, $warehouseId));
    }

    /**
     * @return array<string, mixed>
     */
    private function formData(Request $request): array
    {
        return [
            'employees' => $this->balances->employeesFor($request->user()),
            'warehouses' => Warehouse::where('disabled', false)->orderBy('warehouse_name')->get(['id', 'warehouse_name']),
        ];
    }
}
