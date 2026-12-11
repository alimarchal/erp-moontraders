<?php

namespace App\Http\Controllers\Reports;

use App\Enums\DocumentType;
use App\Http\Controllers\Controller;
use App\Http\Requests\PostLedgerRegisterRequest;
use App\Http\Requests\StoreLedgerRegisterRequest;
use App\Http\Requests\UpdateLedgerRegisterRequest;
use App\Models\BankAccount;
use App\Models\LedgerRegister;
use App\Models\Supplier;
use App\Services\InvestmentSummaryService;
use App\Services\LedgerRegisterService;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class LedgerRegisterController extends Controller implements HasMiddleware
{
    public function __construct(
        private LedgerRegisterService $ledgerService,
        private InvestmentSummaryService $investmentSummary,
    ) {}

    public static function middleware(): array
    {
        return [
            new Middleware('can:report-audit-ledger-register', only: ['index']),
            new Middleware('can:report-audit-ledger-register-create', only: ['store']),
            new Middleware('can:report-audit-ledger-register-edit', only: ['update']),
            new Middleware('can:report-audit-ledger-register-delete', only: ['destroy']),
            new Middleware('can:report-audit-ledger-register-set-opening-balance', only: ['updateOpeningBalance']),
            new Middleware('can:report-audit-ledger-register-post', only: ['post']),
        ];
    }

    public function index(Request $request)
    {
        $perPage = $request->input('per_page', 50);
        $perPage = \in_array($perPage, [10, 25, 50, 100, 250, 'all']) ? $perPage : 50;

        // The PDF is the whole ledger for the chosen supplier and period, A4, portrait unless asked otherwise.
        $isPdf = $request->query('format') === 'pdf';
        $perPage = $isPdf ? 'all' : $perPage;

        $userSupplierId = $this->getUserSupplierScope();
        $requestedSupplierId = $request->input('filter.supplier_id');

        if ($requestedSupplierId && $userSupplierId !== null && (int) $requestedSupplierId !== $userSupplierId) {
            abort(403, 'You do not have permission to filter by this supplier.');
        }

        $supplierId = $userSupplierId ?? ($requestedSupplierId ? (int) $requestedSupplierId : null);

        // Date range defaults: current month
        $dateFrom = $request->input('filter.date_from', now()->startOfMonth()->toDateString());
        $dateTo = $request->input('filter.date_to', now()->endOfMonth()->toDateString());

        // Nothing is chosen for the user: the register opens empty until a supplier is picked.
        $query = LedgerRegister::query()
            ->with('supplier')
            ->when($supplierId, fn ($q) => $q->forSupplier($supplierId), fn ($q) => $q->whereRaw('1 = 0'))
            ->dateRange($dateFrom, $dateTo);

        if ($request->filled('filter.document_type')) {
            $types = (array) $request->input('filter.document_type');
            $query->whereIn('document_type', $types);
        }

        if ($request->filled('filter.document_number')) {
            $query->where('document_number', 'like', '%'.$request->input('filter.document_number').'%');
        }

        if ($request->filled('filter.sap_code')) {
            $query->where('sap_code', 'like', '%'.$request->input('filter.sap_code').'%');
        }

        if ($request->filled('filter.balance_min')) {
            $query->where('balance', '>=', $request->input('filter.balance_min'));
        }

        if ($request->filled('filter.balance_max')) {
            $query->where('balance', '<=', $request->input('filter.balance_max'));
        }

        $sortDirection = $request->input('sort', 'asc');
        $sortDirection = in_array($sortDirection, ['asc', 'desc']) ? $sortDirection : 'asc';
        $ledgerBalanceExpression = LedgerRegister::BALANCE_EXPRESSION;
        $obBalanceExpression = 'CASE WHEN opening_balance != 0 THEN opening_balance ELSE (online_amount - invoice_amount) END';

        $query->orderBy('transaction_date', $sortDirection)->orderBy('id', $sortDirection);

        // Calculate running balance considering entries before the current page
        $allFilteredQuery = LedgerRegister::query()
            ->when($supplierId, fn ($q) => $q->forSupplier($supplierId), fn ($q) => $q->whereRaw('1 = 0'))
            ->dateRange($dateFrom, $dateTo);

        if ($request->filled('filter.document_type')) {
            $allFilteredQuery->whereIn('document_type', (array) $request->input('filter.document_type'));
        }
        if ($request->filled('filter.document_number')) {
            $allFilteredQuery->where('document_number', 'like', '%'.$request->input('filter.document_number').'%');
        }
        if ($request->filled('filter.sap_code')) {
            $allFilteredQuery->where('sap_code', 'like', '%'.$request->input('filter.sap_code').'%');
        }

        // Column totals (exclude OB entries — OB is a balance, not an amount)
        $totals = (clone $allFilteredQuery)->where('document_type', '!=', DocumentType::Ob->value)->selectRaw('
            COALESCE(SUM(opening_balance), 0) as total_opening_balance,
            COALESCE(SUM(online_amount), 0) as total_online,
            COALESCE(SUM(invoice_amount), 0) as total_invoice,
            COALESCE(SUM(expenses_amount), 0) as total_expenses,
            COALESCE(SUM(za_point_five_percent_amount), 0) as total_za,
            COALESCE(SUM(claim_adjust_amount), 0) as total_claim_adjust,
            COALESCE(SUM(bottle_security_amount), 0) as total_bottle_security,
            COUNT(*) as total_entries
        ')->first();

        // Sum of OB entries within the date range.
        $obTotalInRange = (float) (clone $allFilteredQuery)->where('document_type', DocumentType::Ob->value)
            ->selectRaw("COALESCE(SUM({$obBalanceExpression}), 0) as balance")
            ->value('balance');

        if ($perPage === 'all') {
            $allEntries = $query->get();
            $entries = new LengthAwarePaginator(
                $allEntries,
                $allEntries->count(),
                $allEntries->count() ?: 1,
                1,
                ['path' => $request->url(), 'query' => $request->query()]
            );
        } else {
            $entries = $query->paginate((int) $perPage)->withQueryString();
        }

        // Opening balance: sum of entries before dateFrom
        $openingBalance = 0;
        if ($supplierId && $dateFrom) {
            $openingBalance = (float) LedgerRegister::where('supplier_id', $supplierId)
                ->where('transaction_date', '<', $dateFrom)
                ->selectRaw("COALESCE(SUM({$ledgerBalanceExpression}), 0) as balance")
                ->value('balance');
        }

        // Calculate running balance for displayed entries
        // Account for entries before current page within the filtered range
        $balanceBeforePage = $openingBalance;
        if ($entries->currentPage() > 1 && $perPage !== 'all') {
            $entriesBeforePage = ($entries->currentPage() - 1) * (int) $perPage;

            $limitedQuery = (clone $allFilteredQuery)
                ->orderBy('transaction_date', $sortDirection)
                ->orderBy('id', $sortDirection)
                ->limit($entriesBeforePage)
                ->select(['opening_balance', 'online_amount', 'invoice_amount', 'expenses_amount', 'za_point_five_percent_amount', 'claim_adjust_amount', 'bottle_security_amount']);

            $beforePageBalance = DB::table(
                DB::raw('('.$limitedQuery->toSql().') as limited_entries')
            )->addBinding($limitedQuery->getBindings(), 'where')
                ->selectRaw("COALESCE(SUM({$ledgerBalanceExpression}), 0) as balance")
                ->value('balance');

            $balanceBeforePage = $openingBalance + (float) $beforePageBalance;
        }

        $runningBalance = $balanceBeforePage;
        $entries->getCollection()->transform(function ($entry) use (&$runningBalance) {
            $runningBalance += (float) $entry->opening_balance;
            $runningBalance += (float) $entry->online_amount
                - (float) $entry->invoice_amount
                - (float) $entry->expenses_amount
                + (float) $entry->za_point_five_percent_amount
                + (float) $entry->claim_adjust_amount
                - (float) $entry->bottle_security_amount;
            $entry->running_balance = round($runningBalance, 2);

            return $entry;
        });

        $currentBalance = $openingBalance
            + (float) $obTotalInRange
            + (float) ($totals->total_opening_balance ?? 0)
            + (float) ($totals->total_online ?? 0)
            - (float) ($totals->total_invoice ?? 0)
            - (float) ($totals->total_expenses ?? 0)
            + (float) ($totals->total_za ?? 0)
            + (float) ($totals->total_claim_adjust ?? 0)
            - (float) ($totals->total_bottle_security ?? 0);

        $suppliers = Supplier::query()
            ->where('disabled', false)
            ->when($userSupplierId !== null, fn ($query) => $query->where('id', $userSupplierId))
            ->orderBy('supplier_name')
            ->get();
        $suppliersWithoutOpeningBalance = $this->suppliersNeedingOpeningBalance()
            ->when($userSupplierId !== null, fn ($query) => $query->where('id', $userSupplierId))
            ->orderBy('supplier_name')
            ->get();
        $selectedSupplier = $supplierId ? Supplier::find($supplierId) : null;
        // The Bottle security column is only shown where it can hold anything, so other suppliers' ledgers keep their layout.
        $showBottleSecurity = (bool) $selectedSupplier?->has_bottle_security
            || (float) ($totals->total_bottle_security ?? 0) !== 0.0;
        $supplierLedgerDateEditable = filter_var(env('SUPPLIER_LEDGER_DATE_EDITABLE', true), FILTER_VALIDATE_BOOLEAN);

        if ($isPdf) {
            if (! $selectedSupplier) {
                return redirect()->route('reports.supplier-ledger-register.index', $request->except(['format', 'orientation']))->with('error', 'Choose a supplier before downloading the PDF.');
            }

            $orientation = $request->query('orientation') === 'landscape' ? 'landscape' : 'portrait';

            return Pdf::loadView('reports.supplier-ledger-register.pdf', compact('entries', 'totals', 'openingBalance', 'currentBalance', 'selectedSupplier', 'dateFrom', 'dateTo', 'orientation', 'showBottleSecurity'))
                ->setPaper('a4', $orientation)
                ->download('supplier-ledger-'.str($selectedSupplier->short_name ?? $selectedSupplier->supplier_name)->slug().'-'.$dateFrom.'-to-'.$dateTo.'.pdf');
        }

        return view('reports.supplier-ledger-register.index', [
            'entries' => $entries,
            'totals' => $totals,
            'openingBalance' => $openingBalance,
            'currentBalance' => $currentBalance,
            'suppliers' => $suppliers,
            'suppliersWithoutOpeningBalance' => $suppliersWithoutOpeningBalance,
            'selectedSupplier' => $selectedSupplier,
            'documentTypes' => DocumentType::cases(),
            'dateFrom' => $dateFrom,
            'dateTo' => $dateTo,
            'supplierLedgerDateEditable' => $supplierLedgerDateEditable,
            'showBottleSecurity' => $showBottleSecurity,
            'bottleSecuritySummary' => $showBottleSecurity && $selectedSupplier
                ? $this->bottleSecuritySummary($selectedSupplier, $dateFrom, $dateTo)
                : null,
            'payingBankAccounts' => BankAccount::query()->active()->whereNotNull('chart_of_account_id')->orderBy('account_name')->get(),
        ]);
    }

    public function store(StoreLedgerRegisterRequest $request)
    {
        $this->authorizeSupplierScope((int) $request->validated()['supplier_id']);

        try {
            DB::transaction(function () use ($request) {
                LedgerRegister::create($request->validated());
                LedgerRegister::recalculateBalances($request->validated()['supplier_id']);
            });

            return redirect()->back()->with('success', 'Ledger entry added successfully.');
        } catch (QueryException $e) {
            Log::error('LedgerRegister store error: '.$e->getMessage());

            return redirect()->back()->withInput()->with('error', 'Failed to add ledger entry. Please try again.');
        }
    }

    public function update(UpdateLedgerRegisterRequest $request, LedgerRegister $ledgerRegister)
    {
        $this->authorizeSupplierScope((int) $ledgerRegister->supplier_id);
        $this->authorizeSupplierScope((int) $request->validated()['supplier_id']);

        // Its journal entry is already in the ledger and is not rewritten by an edit, so the
        // register and the GL would silently disagree from then on.
        if ($ledgerRegister->isPosted()) {
            return redirect()->back()->with('error', 'A posted entry cannot be edited. Its journal entry is already in the general ledger.');
        }

        try {
            DB::transaction(function () use ($request, $ledgerRegister) {
                $originalSupplierId = (int) $ledgerRegister->supplier_id;

                $ledgerRegister->update($request->validated());
                LedgerRegister::recalculateBalances((int) $ledgerRegister->supplier_id);

                if ($originalSupplierId !== (int) $ledgerRegister->supplier_id) {
                    LedgerRegister::recalculateBalances($originalSupplierId);
                }
            });

            return redirect()->back()->with('success', 'Ledger entry updated successfully.');
        } catch (QueryException $e) {
            Log::error('LedgerRegister update error: '.$e->getMessage());

            return redirect()->back()->withInput()->with('error', 'Failed to update ledger entry. Please try again.');
        }
    }

    public function post(PostLedgerRegisterRequest $request, LedgerRegister $ledgerRegister)
    {
        $this->authorizeSupplierScope((int) $ledgerRegister->supplier_id);

        if ($ledgerRegister->isPosted()) {
            return redirect()->back()->with('error', 'Entry is already posted.');
        }

        $bankAccount = $request->filled('bank_account_id') ? BankAccount::find($request->integer('bank_account_id')) : null;

        $result = $this->ledgerService->postEntry($ledgerRegister, $bankAccount);

        if ($result['success']) {
            return redirect()->back()->with('success', $result['message']);
        }

        return redirect()->back()->with('error', $result['message']);
    }

    public function destroy(LedgerRegister $ledgerRegister)
    {
        $this->authorizeSupplierScope((int) $ledgerRegister->supplier_id);

        if ($ledgerRegister->isPosted()) {
            return redirect()->back()->with('error', 'A posted entry cannot be deleted. Its journal entry is already in the general ledger.');
        }

        try {
            $supplierId = $ledgerRegister->supplier_id;

            DB::transaction(function () use ($ledgerRegister, $supplierId) {
                $ledgerRegister->delete();
                LedgerRegister::recalculateBalances($supplierId);
            });

            return redirect()->back()->with('success', 'Ledger entry deleted successfully.');
        } catch (\Throwable $e) {
            Log::error('LedgerRegister destroy error: '.$e->getMessage());

            return redirect()->back()->with('error', 'Failed to delete ledger entry. Please try again.');
        }
    }

    public function updateOpeningBalance(Request $request, Supplier $supplier)
    {
        $this->authorizeSupplierScope((int) $supplier->id);

        $validated = $request->validate([
            'ledger_opening_balance' => ['required', 'numeric'],
            'ledger_opening_balance_date' => ['nullable', 'date'],
        ]);

        if (! $this->suppliersNeedingOpeningBalance()->whereKey($supplier->id)->exists()) {
            return redirect()->back()->with('error', "{$supplier->supplier_name} already has a running ledger (an opening balance, ledger entries, GRNs or stock), so an opening balance cannot be set again.");
        }

        $amount = (float) $validated['ledger_opening_balance'];
        $date = $validated['ledger_opening_balance_date'] ?? now()->toDateString();

        try {
            DB::transaction(function () use ($supplier, $validated, $amount, $date) {
                $supplier->update($validated);

                LedgerRegister::create([
                    'supplier_id' => $supplier->id,
                    'transaction_date' => $date,
                    'document_type' => DocumentType::Ob,
                    'document_number' => "OB-{$supplier->short_name}",
                    'online_amount' => 0,
                    'opening_balance' => $amount,
                    'invoice_amount' => 0,
                    'expenses_amount' => 0,
                    'za_point_five_percent_amount' => 0,
                    'claim_adjust_amount' => 0,
                    'bottle_security_amount' => 0,
                    'remarks' => 'Opening Balance',
                ]);

                LedgerRegister::recalculateBalances($supplier->id);
            });

            return redirect()->back()->with('success', "Opening balance set for {$supplier->supplier_name}. You can post it to GL from the table.");
        } catch (\Throwable $e) {
            Log::error('Failed to set opening balance: '.$e->getMessage());

            return redirect()->back()->with('error', 'Failed to set opening balance. Please try again.');
        }
    }

    /**
     * Suppliers that still need an opening balance: active, with none set, and nothing running yet: no ledger
     * entries (an opening balance line included), no GRNs and no stock. A supplier already trading started its
     * ledger from those, so it is never offered again.
     */
    private function suppliersNeedingOpeningBalance(): Builder
    {
        return Supplier::query()
            ->where('disabled', false)
            ->where(fn ($query) => $query->where('ledger_opening_balance', 0)->orWhereNull('ledger_opening_balance'))
            ->whereNotExists(fn ($query) => $query->select(DB::raw(1))->from('supplier_ledger_registers')
                ->whereColumn('supplier_ledger_registers.supplier_id', 'suppliers.id')->whereNull('supplier_ledger_registers.deleted_at'))
            // An opening-stock GRN is the opening position, not trading: it raises no ledger row, so the
            // supplier still needs its opening balance entered here.
            ->whereNotExists(fn ($query) => $query->select(DB::raw(1))->from('goods_receipt_notes')
                ->whereColumn('goods_receipt_notes.supplier_id', 'suppliers.id')
                ->where(fn ($grn) => $grn->where('goods_receipt_notes.is_opening_stock', false)->orWhereNull('goods_receipt_notes.is_opening_stock')))
            ->where(fn ($query) => $query
                ->whereExists(fn ($grn) => $grn->select(DB::raw(1))->from('goods_receipt_notes')
                    ->whereColumn('goods_receipt_notes.supplier_id', 'suppliers.id')->where('goods_receipt_notes.is_opening_stock', true))
                ->orWhereNotExists(fn ($stock) => $stock->select(DB::raw(1))->from('current_stock')
                    ->join('products', 'products.id', '=', 'current_stock.product_id')
                    ->whereColumn('products.supplier_id', 'suppliers.id')->where('current_stock.quantity_on_hand', '>', 0)));
    }

    private function getUserSupplierScope(): ?int
    {
        $user = auth()->user();

        if ($user->is_super_admin === 'Yes' || $user->hasRole('super-admin') || $user->hasRole('admin')) {
            return null;
        }

        return $user->supplier_id ? (int) $user->supplier_id : null;
    }

    private function authorizeSupplierScope(int $supplierId): void
    {
        $userSupplierId = $this->getUserSupplierScope();

        if ($userSupplierId !== null && $supplierId !== $userSupplierId) {
            abort(403, 'You do not have permission to access this supplier.');
        }
    }

    /**
     * Empty bottle security of a supplier that takes it: what posted settlements collected in the period, and what is
     * still waiting to be handed over to the company with a month-end BS entry (as of the period's last day).
     *
     * @return array{received_bottles: int, refunded_bottles: int, collected: float, pending: float, pending_date: string, suggested_date: string, suggested_document: string}
     */
    private function bottleSecuritySummary(Supplier $supplier, string $dateFrom, string $dateTo): array
    {
        $lines = DB::table('sales_settlement_bottle_securities as b')
            ->join('sales_settlements as ss', 'b.sales_settlement_id', '=', 'ss.id')
            ->where('ss.supplier_id', $supplier->id)
            ->where('ss.status', 'posted')
            ->whereNull('ss.deleted_at')
            ->whereBetween('ss.settlement_date', [$dateFrom, $dateTo])
            ->selectRaw("COALESCE(SUM(CASE WHEN b.entry_type = 'refunded' THEN 0 ELSE b.bottles END), 0) as received_bottles")
            ->selectRaw("COALESCE(SUM(CASE WHEN b.entry_type = 'refunded' THEN b.bottles ELSE 0 END), 0) as refunded_bottles")
            ->selectRaw("COALESCE(SUM(CASE WHEN b.entry_type = 'refunded' THEN -b.amount ELSE b.amount END), 0) as collected")
            ->first();

        $pendingDate = min($dateTo, now()->toDateString());

        return [
            'received_bottles' => (int) $lines->received_bottles,
            'refunded_bottles' => (int) $lines->refunded_bottles,
            'collected' => round((float) $lines->collected, 2),
            'pending' => $this->investmentSummary->getBottleSecurityPayable($supplier->id, $pendingDate),
            'pending_date' => $pendingDate,
            'suggested_date' => $pendingDate,
            'suggested_document' => 'BS-'.($supplier->short_name ?: $supplier->id).'-'.Carbon::parse($pendingDate)->format('Y-m'),
        ];
    }
}
