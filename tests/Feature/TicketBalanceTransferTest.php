<?php

use App\Enums\TicketStatus;
use App\Models\Customer;
use App\Models\CustomerBalanceTransfer;
use App\Models\CustomerEmployeeAccount;
use App\Models\CustomerEmployeeAccountTransaction;
use App\Models\Employee;
use App\Models\Supplier;
use App\Models\Ticket;
use App\Models\User;
use App\Services\CustomerBalanceTransferService;

/*
 * "Shop Balance Transfer" tickets: nothing moves when the ticket is raised; approving moves the
 * amount from one salesman's account to the other's, checked again against the balance of that moment.
 */

beforeEach(function () {
    $this->withoutVite();

    $this->supplier = Supplier::factory()->create(['disabled' => false]);
    $this->otherSupplier = Supplier::factory()->create(['disabled' => false]);

    $this->admin = User::factory()->create(['is_super_admin' => 'Yes']);
    $this->companyUser = User::factory()->create(['supplier_id' => $this->supplier->id]);
    $this->companyUser->assignRole('company-user');

    $this->salesmanA = Employee::factory()->create(['name' => 'Shayan Shah', 'supplier_id' => $this->supplier->id, 'is_active' => true]);
    $this->salesmanB = Employee::factory()->create(['name' => 'Adeel Awan', 'supplier_id' => $this->supplier->id, 'is_active' => true]);
    $this->otherCompanySalesman = Employee::factory()->create(['name' => 'Other Co Man', 'supplier_id' => $this->otherSupplier->id, 'is_active' => true]);
    $this->shop = Customer::factory()->create(['customer_name' => 'Madina Store']);

    $this->accountA = CustomerEmployeeAccount::create([
        'account_number' => 'ACC-T00001', 'customer_id' => $this->shop->id, 'employee_id' => $this->salesmanA->id,
        'opened_date' => now()->subMonth(), 'status' => 'active', 'created_by' => $this->admin->id,
    ]);
    CustomerEmployeeAccountTransaction::create([
        'customer_employee_account_id' => $this->accountA->id, 'transaction_date' => now()->subMonth()->toDateString(),
        'transaction_type' => 'opening_balance', 'debit' => 100000, 'credit' => 0, 'description' => 'Opening', 'created_by' => $this->admin->id,
    ]);

    $this->balances = app(CustomerBalanceTransferService::class);
});

/** @return array<string, mixed> */
function transferTicket(object $t, array $transfer = []): array
{
    return [
        'type' => 'balance_transfer',
        'title' => 'Move Madina Store to Adeel',
        'transfer' => $transfer + [
            'from_employee_id' => $t->salesmanA->id, 'customer_id' => $t->shop->id, 'to_employee_id' => $t->salesmanB->id,
            'full' => '0', 'amount' => '30000', 'reason' => 'Route split',
        ],
    ];
}

it('raises a pending transfer ticket without moving any money', function () {
    $this->actingAs($this->companyUser)->post(route('tickets.store'), transferTicket($this))->assertSessionHasNoErrors();

    $ticket = Ticket::firstOrFail();
    $payload = $ticket->items->first()->payload;

    expect($ticket->status)->toBe(TicketStatus::Pending)
        ->and($ticket->supplier_id)->toBe($this->supplier->id)
        ->and($payload['customer_name'])->toBe('Madina Store')
        ->and((float) $payload['balance_at_submit'])->toBe(100000.0)
        ->and(CustomerBalanceTransfer::count())->toBe(0)
        ->and($this->balances->balance($this->shop->id, $this->salesmanA->id))->toBe(100000.0);
});

it('moves the amount when an admin approves with the password, once', function () {
    $this->actingAs($this->companyUser)->post(route('tickets.store'), transferTicket($this));
    $ticket = Ticket::firstOrFail();

    $this->actingAs($this->admin)->post(route('tickets.approve', $ticket), ['password' => 'password'])->assertSessionHasNoErrors();

    $transfer = CustomerBalanceTransfer::firstOrFail();
    expect($ticket->fresh()->status)->toBe(TicketStatus::Approved)
        ->and($transfer->ticket_id)->toBe($ticket->id)
        ->and($transfer->outTransaction->reference_number)->toBe($ticket->ticket_number)
        ->and($this->balances->balance($this->shop->id, $this->salesmanA->id))->toBe(70000.0)
        ->and($this->balances->balance($this->shop->id, $this->salesmanB->id))->toBe(30000.0)
        ->and($ticket->fresh()->items->first()->payload['transfer_number'])->toBe($transfer->transfer_number)
        ->and($ticket->fresh()->review_remarks)->toContain($transfer->transfer_number);

    $this->actingAs($this->admin)->post(route('tickets.approve', $ticket), ['password' => 'password'])->assertSessionHasErrors();
    expect(CustomerBalanceTransfer::count())->toBe(1);
});

it('asks for the password before approving a transfer', function () {
    $this->actingAs($this->companyUser)->post(route('tickets.store'), transferTicket($this));
    $ticket = Ticket::firstOrFail();

    $this->actingAs($this->admin)->post(route('tickets.approve', $ticket), ['password' => 'wrong'])->assertSessionHasErrors('password');

    expect($ticket->fresh()->status)->toBe(TicketStatus::Pending)->and(CustomerBalanceTransfer::count())->toBe(0);
});

it('refuses to approve when the balance has dropped below the amount since the ticket was raised', function () {
    $this->actingAs($this->companyUser)->post(route('tickets.store'), transferTicket($this, ['amount' => '90000']));
    $ticket = Ticket::firstOrFail();

    CustomerEmployeeAccountTransaction::create([
        'customer_employee_account_id' => $this->accountA->id, 'transaction_date' => now()->toDateString(),
        'transaction_type' => 'recovery_cash', 'debit' => 0, 'credit' => 20000, 'description' => 'Cash recovery', 'created_by' => $this->admin->id,
    ]);

    $this->actingAs($this->admin)->post(route('tickets.approve', $ticket), ['password' => 'password'])->assertSessionHasErrors('amount');

    expect($ticket->fresh()->status)->toBe(TicketStatus::Pending)->and(CustomerBalanceTransfer::count())->toBe(0);
});

it('moves the balance of the approval moment for a full transfer', function () {
    $this->actingAs($this->companyUser)->post(route('tickets.store'), transferTicket($this, ['full' => '1', 'amount' => null]));
    $ticket = Ticket::firstOrFail();

    CustomerEmployeeAccountTransaction::create([
        'customer_employee_account_id' => $this->accountA->id, 'transaction_date' => now()->toDateString(),
        'transaction_type' => 'recovery_cash', 'debit' => 0, 'credit' => 20000, 'description' => 'Cash recovery', 'created_by' => $this->admin->id,
    ]);

    $this->actingAs($this->admin)->post(route('tickets.approve', $ticket), ['password' => 'password'])->assertSessionHasNoErrors();

    expect($this->balances->balance($this->shop->id, $this->salesmanA->id))->toBe(0.0)
        ->and($this->balances->balance($this->shop->id, $this->salesmanB->id))->toBe(80000.0);
});

it('refuses a company user another company\'s salesman, and more than the balance, when raising', function () {
    $this->actingAs($this->companyUser)
        ->post(route('tickets.store'), transferTicket($this, ['to_employee_id' => $this->otherCompanySalesman->id]))
        ->assertSessionHasErrors('transfer.to_employee_id');

    $this->actingAs($this->companyUser)
        ->post(route('tickets.store'), transferTicket($this, ['amount' => '150000']))
        ->assertSessionHasErrors('transfer.amount');

    $this->actingAs($this->companyUser)
        ->post(route('tickets.store'), transferTicket($this, ['reason' => '']))
        ->assertSessionHasErrors('transfer.reason');

    expect(Ticket::count())->toBe(0);
});

it('lets an admin raise a transfer between salesmen of different companies', function () {
    $this->actingAs($this->admin)
        ->post(route('tickets.store'), transferTicket($this, ['to_employee_id' => $this->otherCompanySalesman->id]))
        ->assertSessionHasNoErrors();

    expect(Ticket::count())->toBe(1);
});

it('moves nothing when the ticket is rejected', function () {
    $this->actingAs($this->companyUser)->post(route('tickets.store'), transferTicket($this));
    $ticket = Ticket::firstOrFail();

    $this->actingAs($this->admin)->post(route('tickets.reject', $ticket), ['review_remarks' => 'Not now'])->assertSessionHasNoErrors();

    expect(CustomerBalanceTransfer::count())->toBe(0)
        ->and($this->balances->balance($this->shop->id, $this->salesmanA->id))->toBe(100000.0);
});

it('shows the transfer on the form, the ticket page and the list', function () {
    $this->actingAs($this->companyUser)->get(route('tickets.create', ['type' => 'balance_transfer']))
        ->assertOk()->assertSee('Shayan Shah')->assertSee('Adeel Awan')->assertDontSee('Other Co Man');

    $this->actingAs($this->companyUser)->post(route('tickets.store'), transferTicket($this));
    $ticket = Ticket::firstOrFail();

    $this->actingAs($this->admin)->get(route('tickets.show', $ticket))
        ->assertOk()->assertSee('Madina Store')->assertSee('Shayan Shah')->assertSee('Adeel Awan')->assertSee('30,000.00')->assertSee('Route split');

    $this->actingAs($this->admin)->get(route('tickets.index'))->assertOk()->assertSee('Madina Store');

    $this->actingAs($this->companyUser)->get(route('tickets.edit', $ticket))->assertOk()->assertSee('Route split');
});

it('returns the shops of the company user\'s own salesman only', function () {
    $this->actingAs($this->companyUser)->getJson(route('tickets.transfer-shops', $this->salesmanA))
        ->assertOk()->assertJsonPath('0.customer_id', $this->shop->id);

    $this->actingAs($this->companyUser)->getJson(route('tickets.transfer-shops', $this->otherCompanySalesman))
        ->assertStatus(422);
});
