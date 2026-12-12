<?php

namespace App\Http\Controllers;

use App\Models\CustomerBalanceTransfer;
use App\Models\Employee;
use App\Services\CustomerBalanceTransferService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Settings › Balance Transfers: a super admin (or anyone given customer-balance-transfer-create) moves a
 * shop's balance from one salesman to another at once, after confirming their password. The list shows
 * every transfer, including those made by approved tickets.
 */
class CustomerBalanceTransferController extends Controller implements HasMiddleware
{
    public function __construct(private CustomerBalanceTransferService $transfers) {}

    public static function middleware(): array
    {
        return [
            new Middleware('can:customer-balance-transfer-list', only: ['index', 'shops', 'balance']),
            new Middleware('can:customer-balance-transfer-create', only: ['create', 'store']),
        ];
    }

    public function index(Request $request): View
    {
        $search = trim((string) $request->input('search'));
        $employeeId = $request->integer('employee_id') ?: null;

        $transfers = CustomerBalanceTransfer::query()
            ->with(['customer:id,customer_code,customer_name', 'fromEmployee:id,employee_code,name', 'toEmployee:id,employee_code,name', 'ticket:id,uuid,ticket_number', 'creator:id,name'])
            ->when($search !== '', fn ($q) => $q->where(fn ($q) => $q
                ->where('transfer_number', 'like', "%{$search}%")
                ->orWhere('reason', 'like', "%{$search}%")
                ->orWhereHas('customer', fn ($c) => $c->where('customer_name', 'like', "%{$search}%")->orWhere('customer_code', 'like', "%{$search}%"))))
            ->when($employeeId, fn ($q, $id) => $q->where(fn ($q) => $q->where('from_employee_id', $id)->orWhere('to_employee_id', $id)))
            ->latest('id')
            ->paginate(25)
            ->withQueryString();

        return view('customer-balance-transfers.index', [
            'transfers' => $transfers,
            'employees' => $this->transfers->employeesFor($request->user()),
            'totalMoved' => (float) CustomerBalanceTransfer::query()->sum('amount'),
        ]);
    }

    public function create(Request $request): View
    {
        return view('customer-balance-transfers.create', [
            'employees' => $this->transfers->employeesFor($request->user()),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'from_employee_id' => ['required', 'integer', 'exists:employees,id'],
            'customer_id' => ['required', 'integer', 'exists:customers,id'],
            'to_employee_id' => ['required', 'integer', 'exists:employees,id', 'different:from_employee_id'],
            'full' => ['nullable', 'boolean'],
            'amount' => ['nullable', 'required_unless:full,1', 'numeric', 'gt:0'],
            'reason' => ['required', 'string', 'max:1000'],
            'password' => ['required', 'string'],
        ], [
            'to_employee_id.different' => 'Pick a different salesman to transfer the balance to.',
            'amount.required_unless' => 'Enter the amount, or tick Full balance.',
        ]);

        if (! Hash::check($data['password'], $request->user()->password)) {
            throw ValidationException::withMessages(['password' => 'Invalid password.']);
        }

        $transfer = $this->transfers->transfer(
            (int) $data['customer_id'],
            (int) $data['from_employee_id'],
            (int) $data['to_employee_id'],
            $request->boolean('full') ? null : (float) $data['amount'],
            $data['reason'],
            $request->user(),
        );

        return redirect()->route('customer-balance-transfers.index')->with('success', sprintf(
            'Transfer %s done: Rs %s of %s moved from %s to %s.',
            $transfer->transfer_number,
            number_format((float) $transfer->amount, 2),
            $transfer->customer->customer_name,
            $transfer->fromEmployee->name,
            $transfer->toEmployee->name,
        ));
    }

    /**
     * Shops holding a balance on this salesman's accounts, for the shop drop-down.
     */
    public function shops(Request $request, Employee $employee): JsonResponse
    {
        $this->transfers->assertEmployeesAllowed($request->user(), $employee->id);

        return response()->json($this->transfers->shopsWithBalance($employee->id));
    }

    /**
     * What one shop owes on one salesman's account, for the "after the transfer" preview.
     */
    public function balance(Request $request): JsonResponse
    {
        $data = $request->validate([
            'customer_id' => ['required', 'integer'],
            'employee_id' => ['required', 'integer', 'exists:employees,id'],
        ]);
        $this->transfers->assertEmployeesAllowed($request->user(), (int) $data['employee_id']);

        return response()->json(['balance' => $this->transfers->balance((int) $data['customer_id'], (int) $data['employee_id'])]);
    }
}
