<?php

use App\Enums\DocumentType;
use App\Models\GoodsReceiptNote;
use App\Models\LedgerRegister;
use App\Models\Supplier;
use App\Models\User;
use Spatie\Permission\Models\Permission;

beforeEach(function () {
    Permission::findOrCreate('report-audit-ledger-register');
    Permission::findOrCreate('report-audit-ledger-register-manage');
    Permission::findOrCreate('report-audit-ledger-register-create');
    Permission::findOrCreate('report-audit-ledger-register-edit');
    Permission::findOrCreate('report-audit-ledger-register-delete');
    Permission::findOrCreate('report-audit-ledger-register-set-opening-balance');

    $this->user = User::factory()->create();
    $this->user->givePermissionTo('report-audit-ledger-register');
    $this->user->givePermissionTo([
        'report-audit-ledger-register-create',
        'report-audit-ledger-register-edit',
        'report-audit-ledger-register-delete',
        'report-audit-ledger-register-set-opening-balance',
    ]);

    $this->supplier = Supplier::factory()->create([
        'supplier_name' => 'Nestlé Pakistan',
        'short_name' => 'Nestle',
        'disabled' => false,
    ]);
});

test('ledger register page loads for authenticated user', function () {
    $this->actingAs($this->user)
        ->get(route('reports.supplier-ledger-register.index'))
        ->assertSuccessful();
});

test('ledger register does not load a default supplier for unrestricted users', function () {
    $this->actingAs($this->user)
        ->get(route('reports.supplier-ledger-register.index'))
        ->assertSuccessful()
        ->assertViewHas('selectedSupplier', null);
});

test('ledger register is scoped to authenticated users supplier', function () {
    $otherSupplier = Supplier::factory()->create([
        'supplier_name' => 'Other Supplier',
        'disabled' => false,
    ]);

    LedgerRegister::factory()->online()->create([
        'supplier_id' => $this->supplier->id,
        'transaction_date' => now()->format('Y-m-d'),
        'online_amount' => 1000,
    ]);

    LedgerRegister::factory()->online()->create([
        'supplier_id' => $otherSupplier->id,
        'transaction_date' => now()->format('Y-m-d'),
        'online_amount' => 2000,
    ]);

    $this->user->forceFill(['supplier_id' => $this->supplier->id])->save();

    $response = $this->actingAs($this->user)
        ->get(route('reports.supplier-ledger-register.index'));

    $response->assertSuccessful()
        ->assertSee('1,000.00')
        ->assertDontSee('2,000.00')
        ->assertViewHas('selectedSupplier', fn ($supplier) => $supplier?->is($this->supplier));

    expect($response->viewData('suppliers'))->toHaveCount(1);
});

test('ledger register blocks scoped users from filtering another supplier', function () {
    $otherSupplier = Supplier::factory()->create(['disabled' => false]);

    $this->user->forceFill(['supplier_id' => $this->supplier->id])->save();

    $this->actingAs($this->user)
        ->get(route('reports.supplier-ledger-register.index', [
            'filter' => ['supplier_id' => $otherSupplier->id],
        ]))
        ->assertForbidden();
});

test('ledger register requires authentication', function () {
    $this->get(route('reports.supplier-ledger-register.index'))
        ->assertRedirect(route('login'));
});

test('ledger register requires permission', function () {
    $userWithoutPermission = User::factory()->create();

    $this->actingAs($userWithoutPermission)
        ->get(route('reports.supplier-ledger-register.index'))
        ->assertForbidden();
});

test('ledger register shows entries for selected supplier', function () {
    LedgerRegister::factory()->online()->create([
        'supplier_id' => $this->supplier->id,
        'transaction_date' => now()->format('Y-m-d'),
        'online_amount' => 5000000,
    ]);
    LedgerRegister::recalculateBalances($this->supplier->id);

    $this->actingAs($this->user)
        ->get(route('reports.supplier-ledger-register.index', [
            'filter' => ['supplier_id' => $this->supplier->id],
        ]))
        ->assertSuccessful()
        ->assertSee('5,000,000.00');
});

test('ledger register filters by date range', function () {
    LedgerRegister::factory()->online()->create([
        'supplier_id' => $this->supplier->id,
        'transaction_date' => '2026-01-15',
        'online_amount' => 1234567,
    ]);
    LedgerRegister::factory()->online()->create([
        'supplier_id' => $this->supplier->id,
        'transaction_date' => '2026-02-15',
        'online_amount' => 2000000,
    ]);

    $response = $this->actingAs($this->user)
        ->get(route('reports.supplier-ledger-register.index', [
            'filter' => [
                'supplier_id' => $this->supplier->id,
                'date_from' => '2026-02-01',
                'date_to' => '2026-02-28',
            ],
        ]));

    $response->assertSuccessful()
        ->assertSee('2,000,000.00');

    // The Jan entry amount should not appear as a table entry (only as opening balance)
    expect($response->getContent())->not->toContain('1,234,567.00</td>');
});

test('ledger register filters by document type', function () {
    LedgerRegister::factory()->online()->create([
        'supplier_id' => $this->supplier->id,
        'transaction_date' => now()->format('Y-m-d'),
        'online_amount' => 5000000,
    ]);
    LedgerRegister::factory()->invoice()->create([
        'supplier_id' => $this->supplier->id,
        'transaction_date' => now()->format('Y-m-d'),
        'invoice_amount' => 1000000,
    ]);

    $this->actingAs($this->user)
        ->get(route('reports.supplier-ledger-register.index', [
            'filter' => [
                'supplier_id' => $this->supplier->id,
                'document_type' => [DocumentType::Dz->value],
            ],
        ]))
        ->assertSuccessful()
        ->assertSee('5,000,000.00');
});

test('can store a new ledger register entry', function () {
    $this->actingAs($this->user)
        ->post(route('reports.supplier-ledger-register.store'), [
            'supplier_id' => $this->supplier->id,
            'transaction_date' => '2026-02-02',
            'document_type' => DocumentType::Dz->value,
            'online_amount' => 5000000,
        ])
        ->assertRedirect();

    $this->assertDatabaseHas('supplier_ledger_registers', [
        'supplier_id' => $this->supplier->id,
        'transaction_date' => '2026-02-02',
        'document_type' => DocumentType::Dz->value,
        'online_amount' => 5000000,
    ]);
});

test('can update a ledger register entry', function () {
    $entry = LedgerRegister::factory()->online()->create([
        'supplier_id' => $this->supplier->id,
        'transaction_date' => '2026-02-02',
        'online_amount' => 5000000,
    ]);

    $this->actingAs($this->user)
        ->put(route('reports.supplier-ledger-register.update', $entry), [
            'supplier_id' => $this->supplier->id,
            'transaction_date' => '2026-02-02',
            'document_type' => DocumentType::Dz->value,
            'online_amount' => 7000000,
        ])
        ->assertRedirect();

    $entry->refresh();
    expect((float) $entry->online_amount)->toBe(7000000.00);
});

test('can delete a ledger register entry', function () {
    $entry = LedgerRegister::factory()->online()->create([
        'supplier_id' => $this->supplier->id,
        'transaction_date' => '2026-02-02',
        'online_amount' => 5000000,
    ]);

    $this->actingAs($this->user)
        ->delete(route('reports.supplier-ledger-register.destroy', $entry))
        ->assertRedirect();

    $this->assertSoftDeleted('supplier_ledger_registers', ['id' => $entry->id]);
});

test('balance recalculates correctly after store', function () {
    // First entry: Online 5M
    $this->actingAs($this->user)
        ->post(route('reports.supplier-ledger-register.store'), [
            'supplier_id' => $this->supplier->id,
            'transaction_date' => '2026-02-01',
            'document_type' => DocumentType::Dz->value,
            'online_amount' => 5000000,
        ]);

    // Second entry: Invoice 2M with ZA 10000
    $this->actingAs($this->user)
        ->post(route('reports.supplier-ledger-register.store'), [
            'supplier_id' => $this->supplier->id,
            'transaction_date' => '2026-02-02',
            'document_type' => DocumentType::Dr->value,
            'document_number' => '1073527835',
            'invoice_amount' => 2000000,
            'za_point_five_percent_amount' => 10000,
        ]);

    $entries = LedgerRegister::where('supplier_id', $this->supplier->id)
        ->orderBy('transaction_date')
        ->orderBy('id')
        ->get();

    // First entry balance: 0 + 5000000 = 5000000
    expect((float) $entries[0]->balance)->toBe(5000000.00);
    // Second entry balance: 5000000 - 2000000 + 10000 = 3010000
    expect((float) $entries[1]->balance)->toBe(3010000.00);
});

test('balance recalculates correctly after update', function () {
    $entry1 = LedgerRegister::factory()->online()->create([
        'supplier_id' => $this->supplier->id,
        'transaction_date' => '2026-02-01',
        'online_amount' => 5000000,
    ]);
    $entry2 = LedgerRegister::factory()->invoice()->create([
        'supplier_id' => $this->supplier->id,
        'transaction_date' => '2026-02-02',
        'invoice_amount' => 2000000,
        'za_point_five_percent_amount' => 10000,
    ]);
    LedgerRegister::recalculateBalances($this->supplier->id);

    // Update first entry to 3M
    $this->actingAs($this->user)
        ->put(route('reports.supplier-ledger-register.update', $entry1), [
            'supplier_id' => $this->supplier->id,
            'transaction_date' => '2026-02-01',
            'document_type' => DocumentType::Dz->value,
            'online_amount' => 3000000,
        ]);

    $entry1->refresh();
    $entry2->refresh();

    // First entry balance: 0 + 3000000 = 3000000
    expect((float) $entry1->balance)->toBe(3000000.00);
    // Second entry balance: 3000000 - 2000000 + 10000 = 1010000
    expect((float) $entry2->balance)->toBe(1010000.00);
});

test('balance recalculates correctly after delete', function () {
    $entry1 = LedgerRegister::factory()->online()->create([
        'supplier_id' => $this->supplier->id,
        'transaction_date' => '2026-02-01',
        'online_amount' => 5000000,
    ]);
    $entry2 = LedgerRegister::factory()->online()->create([
        'supplier_id' => $this->supplier->id,
        'transaction_date' => '2026-02-02',
        'online_amount' => 3000000,
    ]);
    $entry3 = LedgerRegister::factory()->invoice()->create([
        'supplier_id' => $this->supplier->id,
        'transaction_date' => '2026-02-03',
        'invoice_amount' => 1000000,
        'za_point_five_percent_amount' => 5000,
    ]);
    LedgerRegister::recalculateBalances($this->supplier->id);

    // Delete middle entry
    $this->actingAs($this->user)
        ->delete(route('reports.supplier-ledger-register.destroy', $entry2));

    $entry1->refresh();
    $entry3->refresh();

    // First entry balance: 0 + 5000000 = 5000000
    expect((float) $entry1->balance)->toBe(5000000.00);
    // Third entry balance: 5000000 - 1000000 + 5000 = 4005000 (skips deleted entry2)
    expect((float) $entry3->balance)->toBe(4005000.00);
});

test('store requires authentication', function () {
    $this->post(route('reports.supplier-ledger-register.store'), [
        'supplier_id' => $this->supplier->id,
        'transaction_date' => '2026-02-02',
        'document_type' => DocumentType::Dz->value,
        'online_amount' => 5000000,
    ])->assertRedirect(route('login'));
});

test('store requires create permission', function () {
    $viewOnlyUser = User::factory()->create();
    $viewOnlyUser->givePermissionTo('report-audit-ledger-register');

    $this->actingAs($viewOnlyUser)
        ->post(route('reports.supplier-ledger-register.store'), [
            'supplier_id' => $this->supplier->id,
            'transaction_date' => '2026-02-02',
            'document_type' => DocumentType::Dz->value,
            'online_amount' => 5000000,
        ])
        ->assertForbidden();
});

test('store validates required fields', function () {
    $this->actingAs($this->user)
        ->post(route('reports.supplier-ledger-register.store'), [])
        ->assertSessionHasErrors(['supplier_id', 'transaction_date']);
});

test('can update supplier opening balance', function () {
    $this->actingAs($this->user)
        ->put(route('reports.supplier-ledger-register.opening-balance.update', $this->supplier), [
            'ledger_opening_balance' => 500000,
            'ledger_opening_balance_date' => '2026-01-01',
        ])
        ->assertRedirect();

    $this->supplier->refresh();
    expect((float) $this->supplier->ledger_opening_balance)->toBe(500000.00);
    expect($this->supplier->ledger_opening_balance_date->format('Y-m-d'))->toBe('2026-01-01');

    $this->assertDatabaseHas('supplier_ledger_registers', [
        'supplier_id' => $this->supplier->id,
        'document_type' => DocumentType::Ob->value,
        'opening_balance' => 500000,
        'online_amount' => 0,
        'invoice_amount' => 0,
    ]);
});

test('opening balance is included in running balance calculation', function () {
    $this->actingAs($this->user)
        ->put(route('reports.supplier-ledger-register.opening-balance.update', $this->supplier), [
            'ledger_opening_balance' => 500000,
            'ledger_opening_balance_date' => '2026-01-01',
        ])
        ->assertRedirect();

    $this->actingAs($this->user)
        ->post(route('reports.supplier-ledger-register.store'), [
            'supplier_id' => $this->supplier->id,
            'transaction_date' => '2026-02-01',
            'document_type' => DocumentType::Dz->value,
            'online_amount' => 3000000,
        ]);

    $latestEntry = LedgerRegister::where('supplier_id', $this->supplier->id)
        ->orderBy('transaction_date')
        ->orderBy('id')
        ->get()
        ->last();

    expect((float) $latestEntry->balance)->toBe(3500000.00);
});

test('opening balance shows on ledger register page', function () {
    $this->actingAs($this->user)
        ->put(route('reports.supplier-ledger-register.opening-balance.update', $this->supplier), [
            'ledger_opening_balance' => 250000,
            'ledger_opening_balance_date' => '2026-01-01',
        ])
        ->assertRedirect();

    LedgerRegister::factory()->online()->create([
        'supplier_id' => $this->supplier->id,
        'transaction_date' => '2026-01-15',
        'online_amount' => 1000000,
    ]);
    LedgerRegister::recalculateBalances($this->supplier->id);

    $this->actingAs($this->user)
        ->get(route('reports.supplier-ledger-register.index', [
            'filter' => [
                'supplier_id' => $this->supplier->id,
                'date_from' => '2026-02-01',
                'date_to' => '2026-02-28',
            ],
        ]))
        ->assertSuccessful()
        ->assertSee('1,250,000.00'); // 250000 opening + 1000000 entry before Feb
});

test('opening balance requires set opening balance permission', function () {
    $viewOnlyUser = User::factory()->create();
    $viewOnlyUser->givePermissionTo('report-audit-ledger-register');

    $this->actingAs($viewOnlyUser)
        ->put(route('reports.supplier-ledger-register.opening-balance.update', $this->supplier), [
            'ledger_opening_balance' => 500000,
        ])
        ->assertForbidden();
});

test('scoped users cannot store entries for another supplier', function () {
    $otherSupplier = Supplier::factory()->create(['disabled' => false]);

    $this->user->forceFill(['supplier_id' => $this->supplier->id])->save();

    $this->actingAs($this->user)
        ->post(route('reports.supplier-ledger-register.store'), [
            'supplier_id' => $otherSupplier->id,
            'transaction_date' => '2026-02-02',
            'document_type' => DocumentType::Dz->value,
            'online_amount' => 5000000,
        ])
        ->assertForbidden();
});

test('opening balance validates required fields', function () {
    $this->actingAs($this->user)
        ->put(route('reports.supplier-ledger-register.opening-balance.update', $this->supplier), [])
        ->assertSessionHasErrors(['ledger_opening_balance']);
});

test('negative opening balance works correctly', function () {
    $this->actingAs($this->user)
        ->put(route('reports.supplier-ledger-register.opening-balance.update', $this->supplier), [
            'ledger_opening_balance' => -200000,
        ])
        ->assertRedirect();

    $this->supplier->refresh();
    expect((float) $this->supplier->ledger_opening_balance)->toBe(-200000.00);

    $this->assertDatabaseHas('supplier_ledger_registers', [
        'supplier_id' => $this->supplier->id,
        'document_type' => DocumentType::Ob->value,
        'opening_balance' => -200000,
        'online_amount' => 0,
        'invoice_amount' => 0,
    ]);
});

test('the old ledger register address moves to the supplier ledger register', function () {
    $this->actingAs(User::factory()->create())->get('/reports/ledger-register?filter%5Bsupplier_id%5D=6')
        ->assertRedirect('/reports/supplier-ledger-register?filter%5Bsupplier_id%5D=6');
});

test('the ledger lists nothing until a supplier is chosen', function () {
    $this->user->forceFill(['is_super_admin' => 'Yes'])->save();
    LedgerRegister::factory()->create(['supplier_id' => $this->supplier->id, 'transaction_date' => now()->toDateString()]);

    $this->actingAs($this->user)->get(route('reports.supplier-ledger-register.index'))
        ->assertSuccessful()
        ->assertSee('Choose a supplier to open its ledger')
        ->assertViewHas('entries', fn ($entries) => $entries->total() === 0);

    $this->actingAs($this->user)->get(route('reports.supplier-ledger-register.index', ['filter' => ['supplier_id' => $this->supplier->id]]))
        ->assertViewHas('entries', fn ($entries) => $entries->total() === 1)
        ->assertDontSee('Choose a supplier to open its ledger');
});

test('the ledger downloads as an A4 PDF, portrait by default, and asks for a supplier first', function () {
    $this->user->forceFill(['is_super_admin' => 'Yes'])->save();
    LedgerRegister::factory()->create(['supplier_id' => $this->supplier->id, 'transaction_date' => now()->toDateString()]);

    $this->actingAs($this->user)->get(route('reports.supplier-ledger-register.index', ['format' => 'pdf']))
        ->assertRedirect()->assertSessionHas('error');

    $response = $this->actingAs($this->user)->get(route('reports.supplier-ledger-register.index', ['filter' => ['supplier_id' => $this->supplier->id], 'format' => 'pdf']));
    $response->assertOk()->assertHeader('content-type', 'application/pdf');
    expect($response->headers->get('content-disposition'))->toContain('supplier-ledger-nestle');

    $this->actingAs($this->user)->get(route('reports.supplier-ledger-register.index', ['filter' => ['supplier_id' => $this->supplier->id], 'format' => 'pdf', 'orientation' => 'landscape']))
        ->assertOk()->assertHeader('content-type', 'application/pdf');
});

test('only suppliers with nothing running are offered an opening balance', function () {
    $this->user->forceFill(['is_super_admin' => 'Yes'])->save();
    $fresh = Supplier::factory()->create(['supplier_name' => 'New Company', 'disabled' => false, 'ledger_opening_balance' => 0]);
    $this->supplier->update(['ledger_opening_balance' => 0]);
    LedgerRegister::factory()->create(['supplier_id' => $this->supplier->id, 'transaction_date' => now()->toDateString(), 'document_type' => DocumentType::Dr]);

    $offered = $this->actingAs($this->user)->get(route('reports.supplier-ledger-register.index'))->viewData('suppliersWithoutOpeningBalance');
    expect($offered->pluck('id')->all())->toContain($fresh->id)->not->toContain($this->supplier->id);

    $this->actingAs($this->user)->put(route('reports.supplier-ledger-register.opening-balance.update', $this->supplier), ['ledger_opening_balance' => 5000])
        ->assertSessionHas('error');
    expect(LedgerRegister::where('supplier_id', $this->supplier->id)->where('document_type', DocumentType::Ob->value)->count())->toBe(0);
});

test('a supplier whose only GRN is an opening-stock one is still offered an opening balance', function () {
    $this->user->forceFill(['is_super_admin' => 'Yes'])->save();
    $opening = Supplier::factory()->create(['disabled' => false, 'ledger_opening_balance' => 0]);
    $trading = Supplier::factory()->create(['disabled' => false, 'ledger_opening_balance' => 0]);
    GoodsReceiptNote::factory()->create(['supplier_id' => $opening->id, 'is_opening_stock' => true]);
    GoodsReceiptNote::factory()->create(['supplier_id' => $trading->id, 'is_opening_stock' => false]);

    $offered = $this->actingAs($this->user)->get(route('reports.supplier-ledger-register.index'))->viewData('suppliersWithoutOpeningBalance');
    expect($offered->pluck('id')->all())->toContain($opening->id)->not->toContain($trading->id);
});

test('the opening balances card is only for users allowed to set them', function () {
    $viewer = User::factory()->create();
    $viewer->givePermissionTo('report-audit-ledger-register');
    Supplier::factory()->create(['disabled' => false, 'ledger_opening_balance' => 0]);

    $this->actingAs($viewer)->get(route('reports.supplier-ledger-register.index'))->assertDontSee('without one');
    $this->actingAs($this->user)->get(route('reports.supplier-ledger-register.index'))->assertSee('without one');
});

test('the ledger page carries its Urdu help with the ledger flow', function () {
    $this->actingAs($this->user)->get(route('reports.supplier-ledger-register.index'))
        ->assertSee('Help: Supplier Ledger Register')
        ->assertSee('flow-supplier-ledger', false)
        ->assertSee('data-topic="opening"', false);
});

test('entries are added from a wide sheet that reopens with the typed values when something is wrong', function () {
    $this->user->forceFill(['is_super_admin' => 'Yes'])->save();
    $page = route('reports.supplier-ledger-register.index', ['filter' => ['supplier_id' => $this->supplier->id]]);

    $this->actingAs($this->user)->get($page)
        ->assertSee('Add ledger entry')
        ->assertSee('Effect on balance')
        ->assertSee('open: false', false);

    $this->actingAs($this->user)->from($page)->post(route('reports.supplier-ledger-register.store'), [
        '_form' => 'add', 'supplier_id' => $this->supplier->id, 'transaction_date' => now()->toDateString(), 'online_amount' => 250000, 'document_type' => 'DZ',
    ])->assertRedirect($page);
    expect(LedgerRegister::where('supplier_id', $this->supplier->id)->where('online_amount', 250000)->exists())->toBeTrue();

    $this->actingAs($this->user)->from($page)->post(route('reports.supplier-ledger-register.store'), ['_form' => 'add', 'supplier_id' => $this->supplier->id])
        ->assertSessionHasErrors('transaction_date');
    $this->actingAs($this->user)->get($page)->assertSee('open: true', false);
});
