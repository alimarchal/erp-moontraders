<?php

use App\Models\Company;
use App\Models\Employee;
use App\Models\ExpenseCategory;
use App\Models\ExpenseVendor;
use App\Models\ExpenseVoucher;
use App\Models\SalesSettlement;
use App\Models\SalesSettlementCashDenomination;
use App\Models\Supplier;
use App\Models\User;
use App\Services\AccountingService;
use App\Services\ExpenseVoucherService;
use App\Support\CashNotes;
use Illuminate\Database\QueryException;
use Spatie\Permission\Models\Permission;

beforeEach(function () {
    foreach (['list', 'create', 'edit', 'approve', 'print', 'reverse', 'view-company'] as $action) {
        Permission::findOrCreate('expense-voucher-'.$action);
    }

    $this->ledger = seedExpenseLedger();
    $this->company = Company::first() ?? Company::factory()->create(['company_name' => 'Moon Traders', 'abbr' => 'MT']);
    $this->supplier = Supplier::factory()->create(['short_name' => 'NFL']);

    $this->maker = User::factory()->create(['supplier_id' => $this->supplier->id])
        ->givePermissionTo(['expense-voucher-list', 'expense-voucher-create', 'expense-voucher-edit']);
    $this->checker = User::factory()->create(['supplier_id' => $this->supplier->id])
        ->givePermissionTo(['expense-voucher-list', 'expense-voucher-approve', 'expense-voucher-print', 'expense-voucher-view-company']);

    $this->payload = [
        'payee_type' => 'other',
        'party_name' => 'Ali Tea Stall',
        'expense_category_id' => ExpenseCategory::factory()->create()->id,
        'expense_account_id' => $this->ledger['5221']->id,
        'voucher_date' => now()->toDateString(),
        'owner' => 'supplier:'.$this->supplier->id,
        'amount' => 1500,
        'payment_method' => 'cash',
    ];

    $this->approved = function (array $attributes = []): ExpenseVoucher {
        $voucher = ExpenseVoucher::factory()->pending()->create($attributes + [
            'supplier_id' => $this->supplier->id,
            'expense_account_id' => $this->ledger['5221']->id,
            'payment_type' => ExpenseVoucher::TYPE_CASH,
            'payment_method' => ExpenseVoucher::METHOD_CASH,
            'party_name' => 'Ali Tea Stall',
            'amount' => 1500,
        ]);
        $voucher->forceFill(['created_by' => $this->maker->id])->save();

        return app(ExpenseVoucherService::class)->approve($voucher, $this->checker, CashNotes::fromInput(['1000' => 1, '500' => 1]));
    };
});

it('shows the reverse button only with the permission', function () {
    $voucher = ($this->approved)();
    $reverseUrl = route('expense-vouchers.reverse', $voucher);

    $this->actingAs($this->checker)->get(route('expense-vouchers.show', $voucher))->assertOk()->assertDontSee($reverseUrl, false);

    $this->checker->givePermissionTo('expense-voucher-reverse');
    $this->actingAs($this->checker->fresh())->get(route('expense-vouchers.show', $voucher))->assertOk()
        ->assertSee($reverseUrl, false)
        ->assertSee('name="password"', false);
});

it('shows a reversed banner and no reverse button once reversed', function () {
    $voucher = ($this->approved)();
    $voucher->update(['status' => ExpenseVoucher::STATUS_REVERSED, 'reversed_at' => now(), 'reversed_by' => $this->checker->id, 'reversal_reason' => 'Entered twice by mistake']);
    $this->checker->givePermissionTo('expense-voucher-reverse');

    $this->actingAs($this->checker->fresh())->get(route('expense-vouchers.show', $voucher))->assertOk()
        ->assertSee('Entered twice by mistake')
        ->assertDontSee(route('expense-vouchers.reverse', $voucher), false);
});

it('prints an A4 voucher with the amount in words', function () {
    $voucher = ($this->approved)();

    $this->actingAs($this->checker)->get(route('expense-vouchers.print', $voucher))->assertOk()
        ->assertSee($this->company->company_name)
        ->assertSee('Cash Payment Voucher')
        ->assertSee('one thousand five hundred rupees only')
        ->assertSee('Received by')
        ->assertDontSee('DUPLICATE');

    expect($voucher->fresh()->printed_at)->not->toBeNull();

    $this->actingAs($this->checker)->get(route('expense-vouchers.print', $voucher))->assertOk()->assertSee('DUPLICATE');
    $this->actingAs($this->checker)->get(route('expense-vouchers.print', ['expense_voucher' => $voucher, 'format' => 'slip']))->assertOk()->assertSee('80mm', false);
});

it('keeps the rejection reason after resubmitting', function () {
    $this->actingAs($this->maker)->post(route('expense-vouchers.store'), ['action' => 'submit'] + $this->payload)->assertSessionHasNoErrors();
    $voucher = ExpenseVoucher::first();

    $this->actingAs($this->checker)->post(route('expense-vouchers.reject', $voucher), ['rejection_reason' => 'No receipt attached'])->assertRedirect();
    $this->actingAs($this->maker)->put(route('expense-vouchers.update', $voucher), ['action' => 'submit'] + $this->payload)->assertSessionHasNoErrors();

    expect($voucher->fresh())
        ->status->toBe(ExpenseVoucher::STATUS_PENDING)
        ->rejection_reason->toBe('No receipt attached');
});

it('shows a friendly message for a posting failure', function () {
    $voucher = ExpenseVoucher::factory()->pending()->create(['supplier_id' => $this->supplier->id, 'expense_account_id' => $this->ledger['5221']->id, 'amount' => 1500, 'payment_method' => 'credit', 'payment_type' => 'credit']);
    $voucher->forceFill(['created_by' => $this->maker->id])->save();

    $this->mock(AccountingService::class, fn ($mock) => $mock->shouldReceive('createJournalEntry')
        ->andReturn(['success' => false, 'message' => 'SQLSTATE[23505]: Unique violation']));

    $this->actingAs($this->checker)->followingRedirects()->post(route('expense-vouchers.approve', $voucher), ['approve_without_attachment' => 1])->assertOk()
        ->assertSee('Posting failed. Please contact the admin.')
        ->assertDontSee('SQLSTATE');

    expect($voucher->fresh()->status)->toBe(ExpenseVoucher::STATUS_PENDING);
});

it('uses plain names in validation messages', function () {
    $this->actingAs($this->maker)->post(route('expense-vouchers.store'), ['amount' => 99999999999999] + $this->payload)
        ->assertSessionHasErrors(['amount' => 'Amount is too large.']);

    $this->actingAs($this->maker)->post(route('expense-vouchers.store'), ['payment_method' => 'cheque'] + $this->payload)
        ->assertSessionHasErrors(['bank_account_id' => 'The bank account field is required.', 'cheque_number' => 'The cheque number field is required.']);
});

it('offers the payment method, the banks and employees with their company on the form', function () {
    $this->actingAs($this->maker)->get(route('expense-vouchers.create'))->assertOk()
        ->assertSee('name="payment_method"', false)
        ->assertDontSee('name="payment_type"', false)
        ->assertSee('Credit, pay later')
        ->assertSee('name="bank_account_id"', false)
        ->assertDontSee('name="denom[5000]"', false);

    Employee::factory()->create(['name' => 'Bilal Khan', 'supplier_id' => $this->supplier->id, 'is_active' => true]);

    $this->actingAs($this->maker)->getJson(route('expense-vouchers.employees.search', ['q' => 'Bilal']))->assertOk()
        ->assertJsonPath('results.0.text', 'Bilal Khan · NFL');
});

it('has a reversed tab with its count on the list', function () {
    $voucher = ($this->approved)();
    $voucher->update(['status' => ExpenseVoucher::STATUS_REVERSED]);

    $this->actingAs($this->checker)->get(route('expense-vouchers.index'))->assertOk()
        ->assertSee('filter%5Bstatus%5D=reversed', false);
});

it('asks the checker, not the maker, for the notes of a cash voucher', function () {
    $this->actingAs($this->maker)->post(route('expense-vouchers.store'), ['action' => 'submit'] + $this->payload)->assertSessionHasNoErrors();
    $voucher = ExpenseVoucher::first();

    expect($voucher->status)->toBe(ExpenseVoucher::STATUS_PENDING)->and($voucher->cashPayout)->toBeNull();

    $this->actingAs($this->checker)->get(route('expense-vouchers.show', $voucher))->assertOk()
        ->assertSee('Count the notes and approve')
        ->assertSee('name="denom[5000]"', false);
});

it('refuses to approve a cash voucher without the notes or with notes that do not add up', function () {
    $voucher = ExpenseVoucher::factory()->pending()->create(['supplier_id' => $this->supplier->id, 'expense_account_id' => $this->ledger['5221']->id, 'amount' => 1500, 'payment_method' => 'cash']);
    $voucher->forceFill(['created_by' => $this->maker->id])->save();

    $this->actingAs($this->checker)->post(route('expense-vouchers.approve', $voucher), ['approve_without_attachment' => 1])->assertSessionHasErrors('denom');
    $this->actingAs($this->checker)->post(route('expense-vouchers.approve', $voucher), ['approve_without_attachment' => 1, 'denom' => ['1000' => 1]])
        ->assertSessionHasErrors(['denom' => 'The notes paid out add up to Rs 1,000.00 but the voucher is Rs 1,500.00.']);

    expect($voucher->fresh()->status)->toBe(ExpenseVoucher::STATUS_PENDING)
        ->and($voucher->fresh()->journal_entry_id)->toBeNull()
        ->and($voucher->cashPayout()->exists())->toBeFalse()
        ->and(fn () => app(ExpenseVoucherService::class)->approve($voucher, $this->checker))->toThrow(RuntimeException::class, 'Count the notes paid out');
});

it('saves the notes the checker paid out when approving a cash voucher', function () {
    $voucher = ExpenseVoucher::factory()->pending()->create(['supplier_id' => $this->supplier->id, 'expense_account_id' => $this->ledger['5221']->id, 'amount' => 1505, 'payment_method' => 'cash']);
    $voucher->forceFill(['created_by' => $this->maker->id])->save();

    $this->actingAs($this->checker)->post(route('expense-vouchers.approve', $voucher), ['approve_without_attachment' => 1, 'denom' => ['1000' => 1, '500' => 1, 'coins' => 5]])
        ->assertSessionHas('success');

    $voucher->refresh();
    expect($voucher->status)->toBe(ExpenseVoucher::STATUS_APPROVED)
        ->and($voucher->cashPayout->denom_1000)->toBe(1)
        ->and($voucher->cashPayout->denom_500)->toBe(1)
        ->and((float) $voucher->cashPayout->total_amount)->toBe(1505.0);

    $this->actingAs($this->checker)->get(route('expense-vouchers.show', $voucher))->assertOk()
        ->assertSee('Notes paid out')
        ->assertSee('Counted and handed over by '.$this->checker->name);
});

it('approves a credit voucher without notes', function () {
    $voucher = ExpenseVoucher::factory()->pending()->create(['supplier_id' => $this->supplier->id, 'expense_account_id' => $this->ledger['5221']->id, 'amount' => 1500, 'payment_method' => 'credit', 'payment_type' => 'credit']);
    $voucher->forceFill(['created_by' => $this->maker->id])->save();

    $this->actingAs($this->checker)->post(route('expense-vouchers.approve', $voucher), ['approve_without_attachment' => 1])->assertSessionHas('success');

    expect($voucher->fresh()->status)->toBe(ExpenseVoucher::STATUS_APPROVED)->and($voucher->cashPayout()->exists())->toBeFalse();
});

it('titles the voucher page after the payment method', function (string $method, string $title) {
    $voucher = ExpenseVoucher::factory()->pending()->create([
        'supplier_id' => $this->supplier->id,
        'expense_account_id' => $this->ledger['5221']->id,
        'payment_method' => $method,
        'payment_type' => $method === ExpenseVoucher::METHOD_CREDIT ? ExpenseVoucher::TYPE_CREDIT : ExpenseVoucher::TYPE_CASH,
        'cheque_number' => $method === ExpenseVoucher::METHOD_CHEQUE ? '001122' : null,
    ]);

    $this->actingAs($this->checker)->get(route('expense-vouchers.show', $voucher))->assertOk()
        ->assertSee('<h1 class="ev-doc-title">'.$title.'</h1>', false);
})->with([
    'cash' => ['cash', 'Cash Payment Voucher'],
    'bank transfer' => ['bank_transfer', 'Bank Payment Voucher'],
    'cheque' => ['cheque', 'Cheque Payment Voucher'],
    'credit' => ['credit', 'Credit Expense Voucher'],
]);

it('shows the notes paid out only once a cash voucher is approved', function () {
    $voucher = ($this->approved)();

    $this->actingAs($this->checker)->get(route('expense-vouchers.show', $voucher))->assertOk()
        ->assertSee('Counted and handed over by '.$this->checker->name);

    $voucher->forceFill(['status' => ExpenseVoucher::STATUS_PENDING])->save();

    $this->actingAs($this->checker)->get(route('expense-vouchers.show', $voucher))->assertOk()
        ->assertDontSee('Counted and handed over by');
});

it('offers exactly one primary action for each status', function (string $status, string $viewer, string $primary) {
    $voucher = ExpenseVoucher::factory()->create([
        'supplier_id' => $this->supplier->id,
        'expense_account_id' => $this->ledger['5221']->id,
        'payment_method' => ExpenseVoucher::METHOD_CREDIT,
        'payment_type' => ExpenseVoucher::TYPE_CREDIT,
        'status' => $status,
    ]);
    $voucher->forceFill(['created_by' => $this->maker->id])->save();

    $html = $this->actingAs($this->{$viewer})->get(route('expense-vouchers.show', $voucher))->assertOk()->getContent();

    expect(substr_count($html, 'data-primary-action='))->toBe(1)
        ->and($html)->toContain('data-primary-action="'.$primary.'"');
})->with([
    'draft, maker submits' => ['draft', 'maker', 'submit'],
    'pending, checker approves' => ['pending', 'checker', 'approve'],
    'approved, checker prints' => ['approved', 'checker', 'print'],
    'rejected, maker edits' => ['rejected', 'maker', 'edit'],
]);

it('guards every dialog form against a second click', function () {
    $voucher = ExpenseVoucher::factory()->pending()->create(['supplier_id' => $this->supplier->id, 'expense_account_id' => $this->ledger['5221']->id, 'payment_method' => 'credit', 'payment_type' => 'credit']);
    $voucher->forceFill(['created_by' => $this->maker->id])->save();

    $html = $this->actingAs($this->checker)->get(route('expense-vouchers.show', $voucher))->assertOk()->getContent();

    preg_match_all('/<form method="POST" action="[^"]*expense-vouchers[^"]*"[^>]*>/', $html, $forms);

    expect($forms[0])->toHaveCount(2)
        ->each->toContain('data-once-form');
});

it('opens the list on the vouchers waiting for approval', function () {
    $make = fn (string $status, string $party, string $date) => ExpenseVoucher::factory()->create([
        'supplier_id' => $this->supplier->id, 'expense_account_id' => $this->ledger['5221']->id,
        'status' => $status, 'party_name' => $party, 'voucher_date' => $date,
    ]);
    $make('pending', 'Waiting Party', now()->subMonths(2)->toDateString());
    $make('approved', 'Approved Party', now()->toDateString());
    $make('draft', 'Draft Party', now()->toDateString());
    $parties = fn ($response) => $response->viewData('vouchers')->getCollection()->pluck('party_name')->sort()->values()->all();

    $bare = $this->actingAs($this->checker)->get(route('expense-vouchers.index'))->assertOk();
    expect($parties($bare))->toBe(['Waiting Party'])
        ->and($bare->viewData('statusCounts')->all())->toMatchArray(['pending' => 1, 'approved' => 1, 'draft' => 1]);

    // A status tab with no dates keeps every date; any other filter starts from this month.
    expect($parties($this->actingAs($this->checker)->get(route('expense-vouchers.index', ['filter' => ['status' => 'all']]))))->toBe(['Approved Party', 'Draft Party', 'Waiting Party'])
        ->and($parties($this->actingAs($this->checker)->get(route('expense-vouchers.index', ['filter' => ['search' => 'Party']]))))->toBe(['Approved Party', 'Draft Party']);
});

it('shows a friendly empty state with a way to every voucher when nothing waits for approval', function () {
    ExpenseVoucher::factory()->create(['supplier_id' => $this->supplier->id, 'expense_account_id' => $this->ledger['5221']->id, 'status' => 'approved']);

    $this->actingAs($this->checker)->get(route('expense-vouchers.index'))->assertOk()
        ->assertSee('Nothing is waiting for approval')
        ->assertSee('filter%5Bstatus%5D=all', false);
});

it('asks the checker to confirm before approving a voucher with no receipt', function () {
    $voucher = ExpenseVoucher::factory()->pending()->create(['supplier_id' => $this->supplier->id, 'expense_account_id' => $this->ledger['5221']->id, 'payment_method' => 'credit', 'payment_type' => 'credit']);
    $voucher->forceFill(['created_by' => $this->maker->id])->save();

    $this->actingAs($this->checker)->get(route('expense-vouchers.show', $voucher))->assertOk()
        ->assertSee('No receipt or bill attached to this voucher.')
        ->assertSee('name="approve_without_attachment"', false);

    $this->actingAs($this->checker)->post(route('expense-vouchers.approve', $voucher))->assertSessionHasErrors('approve_without_attachment');
    expect($voucher->fresh()->status)->toBe(ExpenseVoucher::STATUS_PENDING);

    $voucher->attachments()->create(['file_name' => 'bill.jpg', 'file_path' => 'expense-vouchers/bill.jpg', 'file_type' => 'image/jpeg', 'file_size' => 100]);

    $this->actingAs($this->checker)->get(route('expense-vouchers.show', $voucher))->assertOk()->assertDontSee('No receipt or bill attached to this voucher.');
    $this->actingAs($this->checker)->post(route('expense-vouchers.approve', $voucher))->assertSessionHas('success');
    expect($voucher->fresh()->status)->toBe(ExpenseVoucher::STATUS_APPROVED);
});

it('shows the shop on a payee card with its outstanding credit and its last vouchers', function () {
    $shop = ExpenseVendor::factory()->create(['name' => 'Bismillah Autos', 'phone' => '0300-1234567', 'city' => 'Sargodha', 'category' => 'workshop']);
    $base = ['supplier_id' => $this->supplier->id, 'expense_account_id' => $this->ledger['5221']->id, 'expense_vendor_id' => $shop->id, 'payee_type' => 'vendor', 'party_name' => 'Bismillah Autos'];
    $older = ExpenseVoucher::factory()->create($base + ['status' => 'approved', 'payment_type' => 'credit', 'payment_method' => 'credit', 'amount' => 2500, 'paid_amount' => 500, 'voucher_date' => now()->subDays(3)->toDateString()]);
    $voucher = ExpenseVoucher::factory()->pending()->create($base + ['payment_type' => 'credit', 'payment_method' => 'credit', 'amount' => 900]);

    $this->actingAs($this->checker)->get(route('expense-vouchers.show', $voucher))->assertOk()
        ->assertSee('0300-1234567')
        ->assertSee('Sargodha')
        ->assertSee('Workshop / Garage')
        ->assertSee('Rs 2,000.00')
        ->assertSee($older->voucher_number)
        ->assertSee(route('expense-vouchers.show', $older), false);
});

it('hides the reverse button from the maker even with the permission', function () {
    $voucher = ($this->approved)();
    $this->maker->givePermissionTo('expense-voucher-reverse');

    $this->actingAs($this->maker->fresh())->get(route('expense-vouchers.show', $voucher))->assertOk()
        ->assertDontSee(route('expense-vouchers.reverse', $voucher), false);
});

it('prints a reversed voucher marked as reversed with who, when and why', function () {
    $voucher = ($this->approved)();
    $voucher->update(['status' => ExpenseVoucher::STATUS_REVERSED, 'reversed_at' => now(), 'reversed_by' => $this->checker->id, 'reversal_reason' => 'Paid twice by mistake']);

    $this->actingAs($this->checker)->get(route('expense-vouchers.print', $voucher))->assertOk()
        ->assertSee('REVERSED')
        ->assertSee('by '.$this->checker->name)
        ->assertSee('Reason: Paid twice by mistake');
});

it('shows a plain message, never the SQL, when the database throws while approving', function () {
    $voucher = ExpenseVoucher::factory()->pending()->create(['supplier_id' => $this->supplier->id, 'expense_account_id' => $this->ledger['5221']->id, 'amount' => 1500, 'payment_method' => 'credit', 'payment_type' => 'credit']);
    $voucher->forceFill(['created_by' => $this->maker->id])->save();
    $this->partialMock(ExpenseVoucherService::class, fn ($mock) => $mock->shouldReceive('approve')
        ->andThrow(new QueryException('pgsql', 'update expense_vouchers set status = ?', ['approved'], new Exception('SQLSTATE[40001]: Serialization failure'))));

    $this->actingAs($this->checker)->post(route('expense-vouchers.approve', $voucher), ['approve_without_attachment' => 1])
        ->assertSessionHas('error', 'Posting failed. Please contact the admin.');

    expect(json_encode(session()->all()))->not->toContain('SQLSTATE')->not->toContain('update expense_vouchers');
});

it('keeps an old pending voucher on the list after the Pending tab is clicked, with tab counts that match', function () {
    ExpenseVoucher::factory()->create([
        'supplier_id' => $this->supplier->id, 'expense_account_id' => $this->ledger['5221']->id,
        'status' => 'pending', 'party_name' => 'Old Waiting Party', 'voucher_date' => now()->subMonths(2)->toDateString(),
    ]);
    $parties = fn ($response) => $response->viewData('vouchers')->getCollection()->pluck('party_name')->all();

    $bare = $this->actingAs($this->checker)->get(route('expense-vouchers.index'))->assertOk();
    $tab = $this->actingAs($this->checker)->get(route('expense-vouchers.index', ['filter' => ['status' => 'pending']]))->assertOk();

    expect($parties($bare))->toBe(['Old Waiting Party'])
        ->and($parties($tab))->toBe(['Old Waiting Party'])
        ->and($tab->viewData('statusCounts')->get('pending'))->toBe(1)
        ->and($this->actingAs($this->checker)->get(route('expense-vouchers.index', ['filter' => ['status' => 'all']]))->viewData('statusCounts')->get('pending'))->toBe(1);
});

it('shows a shop\'s credit owed only from the vouchers the user may see', function () {
    $shop = ExpenseVendor::factory()->create(['name' => 'Bismillah Autos']);
    $base = ['expense_account_id' => $this->ledger['5221']->id, 'expense_vendor_id' => $shop->id, 'payee_type' => 'vendor', 'party_name' => 'Bismillah Autos', 'payment_type' => 'credit', 'payment_method' => 'credit'];
    ExpenseVoucher::factory()->create($base + ['supplier_id' => $this->supplier->id, 'status' => 'approved', 'amount' => 2500, 'paid_amount' => 500]);
    ExpenseVoucher::factory()->create($base + ['supplier_id' => Supplier::factory()->create()->id, 'status' => 'approved', 'amount' => 9000, 'paid_amount' => 0]);
    $voucher = ExpenseVoucher::factory()->pending()->create($base + ['supplier_id' => $this->supplier->id, 'amount' => 900]);

    $response = $this->actingAs($this->checker)->get(route('expense-vouchers.show', $voucher))->assertOk();

    expect($response->viewData('vendorOutstanding'))->toBe(2000.0);
});

it('marks a reversed voucher clearly on the 80mm slip', function () {
    $voucher = ($this->approved)();
    $voucher->update(['status' => ExpenseVoucher::STATUS_REVERSED, 'reversed_at' => now(), 'reversed_by' => $this->checker->id, 'reversal_reason' => 'Paid twice by mistake']);

    $this->actingAs($this->checker)->get(route('expense-vouchers.print', [$voucher, 'format' => 'slip']))->assertOk()
        ->assertSee('*** REVERSED ***')
        ->assertSee('Paid twice by mistake');
});

it('gives the approve dialog the notes on hand for the company and day, before this voucher', function () {
    $this->travelTo('2026-11-14 10:00:00');
    // beforeEach opened the months around the real today; the voucher below posts on 14 Nov 2026.
    seedExpenseLedger();
    $settlement = SalesSettlement::factory()->create([
        'supplier_id' => $this->supplier->id, 'employee_id' => Employee::factory()->create(['supplier_id' => $this->supplier->id])->id,
        'settlement_date' => '2026-11-14', 'status' => 'posted', 'cash_collected' => 7000,
    ]);
    SalesSettlementCashDenomination::create(['sales_settlement_id' => $settlement->id, 'total_amount' => 7000] + CashNotes::fromInput(['5000' => 1, '1000' => 2])->columns());
    ($this->approved)(['voucher_date' => '2026-11-14']);
    $voucher = ExpenseVoucher::factory()->pending()->create(['supplier_id' => $this->supplier->id, 'expense_account_id' => $this->ledger['5221']->id, 'payment_method' => 'cash', 'payment_type' => 'cash', 'amount' => 50, 'voucher_date' => '2026-11-14']);
    $voucher->forceFill(['created_by' => $this->maker->id])->save();

    $response = $this->actingAs($this->checker)->get(route('expense-vouchers.show', $voucher))->assertOk();

    expect($response->viewData('notesOnHand'))->toBe([
        'counts' => [5000 => 1, 1000 => 1, 500 => -1, 100 => 0, 50 => 0, 20 => 0, 10 => 0],
        'company' => 'NFL',
        'date' => '14 Nov',
    ]);
    $response->assertSee('notes on hand for');
});
