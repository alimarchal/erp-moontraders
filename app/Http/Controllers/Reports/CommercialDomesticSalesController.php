<?php

namespace App\Http\Controllers\Reports;

use App\Exports\CommercialDomesticSalesExport;
use App\Http\Controllers\Controller;
use App\Models\Employee;
use App\Models\Product;
use App\Models\Supplier;
use App\Models\Vehicle;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Commercial / Domestic Sales (reports/commercial-domestic-sales): for suppliers that sell one product at two
 * rates (Nestle 19L), how many units of the posted settlements went at the Commercial rate (the batch selling
 * price) and how many at the Domestic rate, with the value of each and the extra earned on the Domestic units.
 * Rows are grouped by day, salesman, vehicle, product or settlement.
 */
class CommercialDomesticSalesController extends Controller implements HasMiddleware
{
    /** @var array<string, string> */
    public const GROUPS = [
        'day' => 'Day',
        'salesman' => 'Salesman',
        'vehicle' => 'Vehicle',
        'product' => 'Product',
        'settlement' => 'Settlement',
    ];

    public static function middleware(): array
    {
        return [
            new Middleware('can:report-sales-commercial-domestic'),
        ];
    }

    public function index(Request $request): View
    {
        return view('reports.commercial-domestic-sales.index', $this->reportData($request));
    }

    public function exportExcel(Request $request): BinaryFileResponse
    {
        $data = $this->reportData($request);

        return Excel::download(
            new CommercialDomesticSalesExport($data['rows'], $data['totals'], $data['group'], $data['dateFrom'], $data['dateTo']),
            'commercial-domestic-sales-'.$data['dateFrom'].'-to-'.$data['dateTo'].'.xlsx'
        );
    }

    /**
     * @return array{rows: Collection<int, object>, totals: array<string, float|int>, group: string, dateFrom: string, dateTo: string, supplierId: ?int, canViewAllSuppliers: bool, suppliers: Collection<int, Supplier>, employees: Collection<int, Employee>, vehicles: Collection<int, Vehicle>, products: Collection<int, Product>}
     */
    private function reportData(Request $request): array
    {
        $canViewAllSuppliers = $this->canViewAllSuppliers();
        $userSupplierId = auth()->user()->supplier_id ? (int) auth()->user()->supplier_id : null;
        $requestedSupplierId = $request->filled('filter.supplier_id') ? (int) $request->input('filter.supplier_id') : null;

        if ($requestedSupplierId && ! $canViewAllSuppliers && $requestedSupplierId !== $userSupplierId) {
            abort(403, 'You do not have permission to see another company.');
        }

        $supplierId = $canViewAllSuppliers ? $requestedSupplierId : $userSupplierId;
        $seesNothing = ! $canViewAllSuppliers && ! $userSupplierId;
        $dateFrom = rescue(fn () => $request->date('filter.date_from')?->toDateString(), null, false) ?? now()->startOfMonth()->toDateString();
        $dateTo = rescue(fn () => $request->date('filter.date_to')?->toDateString(), null, false) ?? now()->toDateString();
        $group = array_key_exists((string) $request->input('filter.group'), self::GROUPS) ? (string) $request->input('filter.group') : 'day';

        $lines = $this->settlementLines($dateFrom, $dateTo, [
            'supplier_id' => $supplierId,
            'employee_id' => $request->integer('filter.employee_id') ?: null,
            'vehicle_id' => $request->integer('filter.vehicle_id') ?: null,
            'product_id' => $request->integer('filter.product_id') ?: null,
        ], $seesNothing);
        $rows = $this->groupedRows(clone $lines, $group);

        $dualRateSuppliers = Supplier::query()
            ->where('has_domestic_rate', true)
            ->when(! $canViewAllSuppliers, fn ($query) => $query->whereKey($userSupplierId ?? 0))
            ->orderBy('supplier_name')
            ->get(['id', 'supplier_name']);
        $optionSupplierIds = $supplierId ? [$supplierId] : $dualRateSuppliers->pluck('id')->all();

        return [
            'rows' => $rows,
            'totals' => $this->totals($rows, (int) (clone $lines)->distinct()->count('s.id')),
            'group' => $group,
            'dateFrom' => $dateFrom,
            'dateTo' => $dateTo,
            'supplierId' => $supplierId,
            'canViewAllSuppliers' => $canViewAllSuppliers,
            'suppliers' => $dualRateSuppliers,
            'employees' => Employee::query()->whereIn('supplier_id', $optionSupplierIds)->orderBy('name')->get(['id', 'name']),
            'vehicles' => Vehicle::query()->whereIn('supplier_id', $optionSupplierIds)->orderBy('vehicle_number')->get(['id', 'vehicle_number']),
            'products' => Product::query()->whereIn('supplier_id', $optionSupplierIds)->whereNotNull('domestic_selling_price')->orderBy('product_name')->get(['id', 'product_name']),
        ];
    }

    /**
     * Batch lines of posted settlements in the period. Only products that have a Domestic rate, of suppliers that
     * sell at two rates, are counted, plus any line that already holds Domestic units (so history stays if the
     * switch is later turned off).
     *
     * @param  array{supplier_id: ?int, employee_id: ?int, vehicle_id: ?int, product_id: ?int}  $filters
     */
    private function settlementLines(string $dateFrom, string $dateTo, array $filters, bool $seesNothing): QueryBuilder
    {
        return DB::table('sales_settlement_item_batches as b')
            ->join('sales_settlement_items as i', 'i.id', '=', 'b.sales_settlement_item_id')
            ->join('sales_settlements as s', 's.id', '=', 'i.sales_settlement_id')
            ->join('products as p', 'p.id', '=', 'i.product_id')
            ->join('suppliers as sup', 'sup.id', '=', 's.supplier_id')
            ->leftJoin('employees as e', 'e.id', '=', 's.employee_id')
            ->leftJoin('vehicles as v', 'v.id', '=', 's.vehicle_id')
            ->where('s.status', 'posted')
            ->whereNull('s.deleted_at')
            ->whereBetween('s.settlement_date', [$dateFrom, $dateTo])
            ->where(fn ($query) => $query
                ->where(fn ($q) => $q->where('sup.has_domestic_rate', true)->whereNotNull('p.domestic_selling_price'))
                ->orWhere('b.quantity_sold_domestic', '>', 0))
            ->when($filters['supplier_id'], fn ($query, $id) => $query->where('s.supplier_id', $id))
            ->when($filters['employee_id'], fn ($query, $id) => $query->where('s.employee_id', $id))
            ->when($filters['vehicle_id'], fn ($query, $id) => $query->where('s.vehicle_id', $id))
            ->when($filters['product_id'], fn ($query, $id) => $query->where('i.product_id', $id))
            ->when($seesNothing, fn ($query) => $query->whereRaw('1 = 0'));
    }

    /**
     * Commercial and Domestic units and values per group. Commercial units are valued at the batch selling price,
     * Domestic units at the Domestic rate saved on the line.
     *
     * @return Collection<int, object>
     */
    private function groupedRows(QueryBuilder $lines, string $group): Collection
    {
        [$keyColumns, $orderColumn] = match ($group) {
            'salesman' => [['e.id as group_id', 'e.name as label'], 'e.name'],
            'vehicle' => [['v.id as group_id', 'v.vehicle_number as label'], 'v.vehicle_number'],
            'product' => [['p.id as group_id', 'p.product_name as label'], 'p.product_name'],
            'settlement' => [['s.id as group_id', 's.settlement_number as label', 's.settlement_date as settlement_date', 'e.name as salesman', 'v.vehicle_number as vehicle_number'], 's.settlement_date'],
            default => [['s.settlement_date as group_id', 's.settlement_date as label'], 's.settlement_date'],
        };
        $groupColumns = array_map(fn (string $column) => explode(' as ', $column)[0], $keyColumns);
        $domesticPrice = 'COALESCE(b.domestic_selling_price, b.selling_price)';

        return $lines
            ->select($keyColumns)
            ->selectRaw('COUNT(DISTINCT s.id) as settlements')
            ->selectRaw('COALESCE(SUM(b.quantity_sold), 0) as sold')
            ->selectRaw('COALESCE(SUM(b.quantity_sold_domestic), 0) as domestic_qty')
            ->selectRaw('COALESCE(SUM((b.quantity_sold - b.quantity_sold_domestic) * b.selling_price), 0) as commercial_value')
            ->selectRaw("COALESCE(SUM(b.quantity_sold_domestic * {$domesticPrice}), 0) as domestic_value")
            ->selectRaw("COALESCE(SUM(b.quantity_sold_domestic * ({$domesticPrice} - b.selling_price)), 0) as domestic_premium")
            ->groupBy($groupColumns)
            ->orderBy($orderColumn)
            ->orderBy('group_id')
            ->get()
            ->map(function (object $row) {
                $row->sold = (float) $row->sold;
                $row->domestic_qty = (float) $row->domestic_qty;
                $row->commercial_qty = $row->sold - $row->domestic_qty;
                $row->commercial_value = (float) $row->commercial_value;
                $row->domestic_value = (float) $row->domestic_value;
                $row->domestic_premium = (float) $row->domestic_premium;
                $row->total_value = $row->commercial_value + $row->domestic_value;
                $row->domestic_share = $row->sold > 0 ? $row->domestic_qty / $row->sold * 100 : 0.0;

                return $row;
            });
    }

    /**
     * @param  Collection<int, object>  $rows
     * @param  int  $settlements  distinct settlements in the period (one settlement can hold several products)
     * @return array<string, float|int>
     */
    private function totals(Collection $rows, int $settlements): array
    {
        $sold = (float) $rows->sum('sold');
        $domesticQty = (float) $rows->sum('domestic_qty');
        $commercialQty = $sold - $domesticQty;
        $commercialValue = (float) $rows->sum('commercial_value');
        $domesticValue = (float) $rows->sum('domestic_value');

        return [
            'settlements' => $settlements,
            'sold' => $sold,
            'commercial_qty' => $commercialQty,
            'domestic_qty' => $domesticQty,
            'commercial_value' => $commercialValue,
            'domestic_value' => $domesticValue,
            'total_value' => $commercialValue + $domesticValue,
            'domestic_premium' => (float) $rows->sum('domestic_premium'),
            'domestic_share' => $sold > 0 ? $domesticQty / $sold * 100 : 0.0,
            'commercial_rate' => $commercialQty > 0 ? $commercialValue / $commercialQty : 0.0,
            'domestic_rate' => $domesticQty > 0 ? $domesticValue / $domesticQty : 0.0,
        ];
    }

    private function canViewAllSuppliers(): bool
    {
        $user = auth()->user();

        return $user->is_super_admin === 'Yes' || $user->hasRole(['super-admin', 'admin']);
    }
}
