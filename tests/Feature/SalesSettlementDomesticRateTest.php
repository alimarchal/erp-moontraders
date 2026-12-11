<?php

use App\Models\JournalEntry;
use App\Models\SalesSettlement;
use App\Models\Supplier;
use App\Models\Uom;
use App\Models\User;
use App\Services\DistributionService;
use App\Services\SalesSettlementRevertService;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;

/*
 * One product sold at two rates (Nestle 19L): the GRN batch selling price is the Commercial rate and
 * the product's Domestic selling price is the second rate. The settlement says how many of the sold
 * units went at the Domestic rate; stock, goods issue and COGS stay on the one product.
 *
 * Fixture (issueFromTwoBatches): line 1 = P 16 (batch A 10 @ 15, batch B 6 @ 18), line 2 = Q 5 (batch C @ 11).
 * P gets a Domestic rate of 20; Q has none.
 */

/**
 * @return array{fx: array<string, mixed>, user: User, supplier: Supplier}
 */
function domesticRateFixture(bool $supplierHasDomesticRate = true): array
{
    $fx = issueFromTwoBatches();
    seedSettlementPostingAccounts();

    $supplier = Supplier::findOrFail($fx['issue']->supplier_id);
    $supplier->update(['has_domestic_rate' => $supplierHasDomesticRate]);
    $fx['p']->update(['supplier_id' => $supplier->id, 'domestic_selling_price' => 20]);

    return ['fx' => $fx, 'user' => User::factory()->create(['is_super_admin' => 'Yes']), 'supplier' => $supplier];
}

/**
 * The settlement form as the browser sends it: everything sold, with the given Domestic units per batch.
 *
 * @param  array{A?: int, B?: int, C?: int}  $domestic
 */
function domesticRatePayload(array $fx, array $domestic, array $denominations = []): array
{
    $batch = fn (string $key, int $quantity, float $cost, float $sell) => [
        'stock_batch_id' => $fx['batches'][$key], 'batch_code' => 'BATCH-'.$key, 'quantity_issued' => $quantity,
        'quantity_sold' => $quantity, 'quantity_sold_domestic' => $domestic[$key] ?? 0, 'quantity_returned' => 0,
        'quantity_shortage' => 0, 'unit_cost' => $cost, 'selling_price' => $sell, 'is_promotional' => 0,
    ];

    return array_merge([
        'settlement_date' => now()->toDateString(),
        'goods_issue_id' => $fx['issue']->id,
        'items' => [
            [
                'goods_issue_item_id' => $fx['line1']->id, 'product_id' => $fx['p']->id, 'quantity_issued' => 16, 'quantity_sold' => 16,
                'quantity_returned' => 0, 'quantity_shortage' => 0, 'unit_cost' => 10, 'selling_price' => 16.13,
                'batches' => [$batch('A', 10, 10, 15), $batch('B', 6, 12, 18)],
            ],
            [
                'goods_issue_item_id' => $fx['line2']->id, 'product_id' => $fx['q']->id, 'quantity_issued' => 5, 'quantity_sold' => 5,
                'quantity_returned' => 0, 'quantity_shortage' => 0, 'unit_cost' => 8, 'selling_price' => 11,
                'batches' => [$batch('C', 5, 8, 11)],
            ],
        ],
        'credit_sales' => [], 'recoveries_entries' => [], 'bank_transfers' => [], 'bank_slips' => [], 'cheques' => [],
        'expenses' => [], 'advance_taxes' => [], 'percentage_expenses' => [],
        'denom_5000' => 0, 'denom_1000' => 0, 'denom_500' => 0, 'denom_100' => 0, 'denom_50' => 0, 'denom_20' => 0, 'denom_10' => 0, 'denom_coins' => 0,
    ], $denominations);
}

/** Net of debits minus credits on posted journals for one account. */
function domesticGlBalance(string $code): float
{
    return round((float) DB::table('journal_entry_details as line')
        ->join('journal_entries as je', 'je.id', '=', 'line.journal_entry_id')
        ->join('chart_of_accounts as account', 'account.id', '=', 'line.chart_of_account_id')
        ->where('je.status', 'posted')
        ->where('account.account_code', $code)
        ->selectRaw('COALESCE(SUM(line.debit - line.credit), 0) as balance')
        ->value('balance'), 2);
}

it('values the Domestic units at the Domestic rate and keeps the rest at the batch rate', function () {
    ['fx' => $fx, 'user' => $user] = domesticRateFixture();

    // Q has no Domestic rate, so its 3 "Domestic" units are ignored.
    $this->actingAs($user)->post(route('sales-settlements.store'), domesticRatePayload($fx, ['A' => 4, 'B' => 2, 'C' => 3]))
        ->assertRedirect();

    $settlement = SalesSettlement::with('items.batches')->latest('id')->firstOrFail();
    $p = $settlement->items->firstWhere('product_id', $fx['p']->id);
    $q = $settlement->items->firstWhere('product_id', $fx['q']->id);
    $batchA = $p->batches->firstWhere('stock_batch_id', $fx['batches']['A']);

    // A: 6 x 15 + 4 x 20 = 170; B: 4 x 18 + 2 x 20 = 112; Q: 5 x 11 = 55.
    expect((float) $p->total_sales_value)->toBe(282.0)
        ->and((float) $p->quantity_sold)->toBe(16.0)
        ->and((float) $p->quantity_sold_domestic)->toBe(6.0)
        ->and((float) $batchA->quantity_sold_domestic)->toBe(4.0)
        ->and((float) $batchA->selling_price)->toBe(15.0)
        ->and((float) $batchA->domestic_selling_price)->toBe(20.0)
        ->and((float) $q->total_sales_value)->toBe(55.0)
        ->and((float) $q->quantity_sold_domestic)->toBe(0.0)
        ->and($q->batches->first()->domestic_selling_price)->toBeNull()
        ->and((float) $settlement->total_sales_amount)->toBe(337.0)
        // COGS follows the batches only: A 100 + B 72 + C 40.
        ->and((float) $settlement->items->sum('total_cogs'))->toBe(212.0);
});

it('never counts more Domestic units than were sold on a batch', function () {
    ['fx' => $fx, 'user' => $user] = domesticRateFixture();

    $this->actingAs($user)->post(route('sales-settlements.store'), domesticRatePayload($fx, ['A' => 25]))->assertRedirect();

    $p = SalesSettlement::latest('id')->firstOrFail()->items()->where('product_id', $fx['p']->id)->firstOrFail();

    // All 10 of batch A at 20, batch B's 6 at 18.
    expect((float) $p->quantity_sold_domestic)->toBe(10.0)
        ->and((float) $p->total_sales_value)->toBe(308.0);
});

it('ignores the Domestic units for a supplier that does not sell at two rates', function () {
    ['fx' => $fx, 'user' => $user] = domesticRateFixture(supplierHasDomesticRate: false);

    $this->actingAs($user)->post(route('sales-settlements.store'), domesticRatePayload($fx, ['A' => 4, 'B' => 2]))->assertRedirect();

    $settlement = SalesSettlement::latest('id')->firstOrFail();

    expect((float) $settlement->total_sales_amount)->toBe(313.0)
        ->and((float) $settlement->items()->sum('quantity_sold_domestic'))->toBe(0.0);

    $this->actingAs($user)->getJson(url("api/sales-settlements/goods-issues/{$fx['issue']->id}/items"))
        ->assertSuccessful()
        ->assertJsonPath('has_domestic_rate', false)
        ->assertJsonPath('items.0.domestic_selling_price', null);
});

it('sends the Domestic rate to the settlement form only for products that have one', function () {
    ['fx' => $fx, 'user' => $user] = domesticRateFixture();

    $response = $this->actingAs($user)->getJson(url("api/sales-settlements/goods-issues/{$fx['issue']->id}/items"))->assertSuccessful();
    $items = collect($response->json('items'))->keyBy('product_id');

    expect($response->json('has_domestic_rate'))->toBeTrue()
        ->and($items[$fx['p']->id]['domestic_selling_price'])->toEqual(20)
        ->and($items[$fx['q']->id]['domestic_selling_price'])->toBeNull();
});

it('keeps the Domestic rate saved on the settlement when the product rate changes before an edit', function () {
    ['fx' => $fx, 'user' => $user] = domesticRateFixture();
    $this->actingAs($user)->post(route('sales-settlements.store'), domesticRatePayload($fx, ['A' => 4]))->assertRedirect();
    $settlement = SalesSettlement::latest('id')->firstOrFail();

    $fx['p']->update(['domestic_selling_price' => 25]);

    $this->actingAs($user)->get(route('sales-settlements.edit', $settlement))
        ->assertSuccessful()
        ->assertSee('"domestic":4', false)
        ->assertSee('"domestic_selling_price":20', false);

    $this->actingAs($user)->put(route('sales-settlements.update', $settlement), domesticRatePayload($fx, ['A' => 5, 'B' => 1]))
        ->assertRedirect();

    $p = $settlement->fresh()->items()->where('product_id', $fx['p']->id)->firstOrFail();

    // A: 5 x 15 + 5 x 20 = 175; B: 5 x 18 + 1 x 20 = 110, at the saved rate of 20, not the new 25.
    expect((float) $p->quantity_sold_domestic)->toBe(6.0)
        ->and((float) $p->total_sales_value)->toBe(285.0);
});

it('posts the Domestic value as sales, reverts it and posts again with balanced books', function () {
    ['fx' => $fx, 'user' => $user] = domesticRateFixture();

    // Cash 337 = sales with 6 Domestic units of P.
    $payload = domesticRatePayload($fx, ['A' => 4, 'B' => 2], ['denom_100' => 3, 'denom_20' => 1, 'denom_10' => 1, 'denom_coins' => 7]);
    $this->actingAs($user)->post(route('sales-settlements.store'), $payload)->assertRedirect();
    $settlement = SalesSettlement::latest('id')->firstOrFail();
    $distribution = app(DistributionService::class);

    $posted = $distribution->postSalesSettlement($settlement);
    expect($posted['success'])->toBeTrue($posted['message'] ?? '');

    $journal = JournalEntry::with('details')->findOrFail($settlement->fresh()->journal_entry_id);
    expect(domesticGlBalance('4110'))->toBe(-337.0)
        ->and(domesticGlBalance('5111'))->toBe(212.0)
        ->and(domesticGlBalance('1123'))->toBe(0.0)
        ->and(round((float) $journal->details->sum('debit'), 2))->toBe(round((float) $journal->details->sum('credit'), 2));

    $reverted = app(SalesSettlementRevertService::class)->revert($settlement->fresh());
    expect($reverted['success'])->toBeTrue($reverted['message'] ?? '')
        ->and(domesticGlBalance('4110'))->toBe(0.0)
        ->and((float) $settlement->fresh()->items()->sum('quantity_sold_domestic'))->toBe(6.0);

    $again = $distribution->postSalesSettlement($settlement->fresh());
    expect($again['success'])->toBeTrue($again['message'] ?? '')
        ->and(domesticGlBalance('4110'))->toBe(-337.0)
        ->and(domesticGlBalance('5111'))->toBe(212.0);
});

it('keeps the Domestic selling price from the product form', function () {
    $admin = User::factory()->create(['is_super_admin' => 'Yes']);
    ['fx' => $fx] = domesticRateFixture();
    $product = $fx['p'];

    $this->actingAs($admin)->get(route('products.edit', $product))->assertSuccessful()
        ->assertSee('Domestic selling price', false)
        ->assertDontSee('data-testid="product-domestic-rate" style="display:none;"', false);

    $payload = collect($product->only(['product_code', 'product_name', 'uom_id', 'valuation_method', 'unit_sell_price', 'cost_price']))
        ->merge(['uom_id' => Uom::factory()->create()->id, 'valuation_method' => 'FIFO', 'domestic_selling_price' => '22.50', 'is_active' => '1'])->all();
    $this->actingAs($admin)->put(route('products.update', $product), $payload)->assertSessionHasNoErrors();

    expect((float) $product->fresh()->domestic_selling_price)->toBe(22.5);
});

it('hides and clears the Domestic selling price for a supplier that sells at one rate', function () {
    $admin = User::factory()->create(['is_super_admin' => 'Yes']);
    ['fx' => $fx] = domesticRateFixture(supplierHasDomesticRate: false);
    $product = $fx['p'];

    $this->actingAs($admin)->get(route('products.edit', $product))->assertSuccessful()
        ->assertSee('id="pf-domestic-field" data-testid="product-domestic-rate" style="display:none;"', false);
    $this->actingAs($admin)->get(route('products.show', $product))->assertSuccessful()
        ->assertDontSee('Domestic selling price');

    $payload = collect($product->only(['product_code', 'product_name', 'unit_sell_price', 'cost_price']))
        ->merge(['uom_id' => Uom::factory()->create()->id, 'valuation_method' => 'FIFO', 'domestic_selling_price' => '22.50', 'is_active' => '1'])->all();
    $this->actingAs($admin)->put(route('products.update', $product), $payload)->assertSessionHasNoErrors();

    expect($product->fresh()->domestic_selling_price)->toBeNull();
});

it('shows the Commercial and Domestic split on the settlement and its print sheet', function () {
    ['fx' => $fx, 'user' => $user] = domesticRateFixture();
    $this->actingAs($user)->post(route('sales-settlements.store'), domesticRatePayload($fx, ['A' => 4, 'B' => 2]))->assertRedirect();
    $settlement = SalesSettlement::latest('id')->firstOrFail();

    $this->actingAs($user)->get(route('sales-settlements.show', $settlement))
        ->assertSuccessful()
        ->assertSee('Commercial 10', false)
        ->assertSee('Domestic 6 at 20.00', false);

    $this->actingAs($user)->get(route('sales-settlements.create'))
        ->assertSuccessful()
        ->assertSee('کمرشل اور ڈومیسٹک ریٹ (ایک پروڈکٹ، دو ریٹ)', false)
        ->assertSee('domestic-rate-help', false);

    $this->actingAs($user)->get(route('sales-settlements.show', [$settlement, 'layout' => 'print2']))
        ->assertSuccessful()
        ->assertSee('Com 10 · Dom 6', false);
});

it('turns the two rates on and off from the supplier form', function () {
    $admin = User::factory()->create(['is_super_admin' => 'Yes']);

    $this->actingAs($admin)->post(route('suppliers.store'), ['supplier_name' => 'Water Co', 'has_domestic_rate' => '1'])
        ->assertRedirect(route('suppliers.index'));
    $supplier = Supplier::where('supplier_name', 'Water Co')->firstOrFail();
    expect($supplier->has_domestic_rate)->toBeTrue();

    $this->actingAs($admin)->get(route('suppliers.edit', $supplier))->assertSuccessful()->assertSee('Sells at a Commercial and a Domestic rate', false);

    $this->actingAs($admin)->put(route('suppliers.update', $supplier), ['supplier_name' => 'Water Co', 'has_domestic_rate' => '0'])
        ->assertRedirect(route('suppliers.index'));
    expect($supplier->fresh()->has_domestic_rate)->toBeFalse();
});

/** A user who may open the Commercial / Domestic Sales report. */
function domesticReportViewer(array $attributes = ['is_super_admin' => 'Yes']): User
{
    Permission::firstOrCreate(['name' => 'report-sales-commercial-domestic', 'guard_name' => 'web']);
    $viewer = User::factory()->create($attributes);
    $viewer->givePermissionTo('report-sales-commercial-domestic');

    return $viewer;
}

it('reports the Commercial and Domestic units and values of posted settlements', function () {
    ['fx' => $fx, 'user' => $user] = domesticRateFixture();
    $viewer = domesticReportViewer();

    // Cash 337 = 282 for P (6 Domestic units) + 55 for Q.
    $this->actingAs($user)->post(route('sales-settlements.store'), domesticRatePayload($fx, ['A' => 4, 'B' => 2], ['denom_100' => 3, 'denom_20' => 1, 'denom_10' => 1, 'denom_coins' => 7]))->assertRedirect();
    $settlement = SalesSettlement::latest('id')->firstOrFail();

    // A draft settlement is not a sale yet.
    $this->actingAs($viewer)->get(route('reports.commercial-domestic-sales.index'))
        ->assertSuccessful()->assertViewHas('rows', fn ($rows) => $rows->isEmpty());

    $posted = app(DistributionService::class)->postSalesSettlement($settlement);
    expect($posted['success'])->toBeTrue($posted['message'] ?? '');

    // P only (Q has no Domestic rate): Commercial 6 x 15 + 4 x 18 = 162, Domestic 6 x 20 = 120,
    // extra 4 x (20 - 15) + 2 x (20 - 18) = 24, total 282 = the line's sales value.
    $response = $this->actingAs($viewer)->get(route('reports.commercial-domestic-sales.index', ['filter' => ['group' => 'product']]))
        ->assertSuccessful()
        ->assertSee('Commercial / Domestic Sales');
    $row = $response->viewData('rows')->sole();
    $totals = $response->viewData('totals');

    expect((int) $row->group_id)->toBe($fx['p']->id)
        ->and($row->sold)->toBe(16.0)
        ->and($row->commercial_qty)->toBe(10.0)
        ->and($row->domestic_qty)->toBe(6.0)
        ->and(round($row->commercial_value, 2))->toBe(162.0)
        ->and(round($row->domestic_value, 2))->toBe(120.0)
        ->and(round($row->domestic_premium, 2))->toBe(24.0)
        ->and(round($totals['total_value'], 2))->toBe(round((float) $settlement->items()->where('product_id', $fx['p']->id)->value('total_sales_value'), 2))
        ->and($totals['settlements'])->toBe(1)
        ->and(round($totals['domestic_share'], 1))->toBe(37.5);

    $this->actingAs($viewer)->get(route('reports.commercial-domestic-sales.index', ['filter' => ['group' => 'settlement']]))
        ->assertSuccessful()
        ->assertSee($settlement->settlement_number);

    $this->actingAs($viewer)->get(route('reports.commercial-domestic-sales.export.excel', ['filter' => ['group' => 'day']]))
        ->assertDownload();
});

it('leaves out suppliers that sell at one rate and needs its permission', function () {
    ['fx' => $fx, 'user' => $user] = domesticRateFixture(supplierHasDomesticRate: false);

    // One rate only, so the 4 "Domestic" units are ignored: cash 313 = 10 x 15 + 6 x 18 + 55.
    $this->actingAs($user)->post(route('sales-settlements.store'), domesticRatePayload($fx, ['A' => 4], ['denom_100' => 3, 'denom_10' => 1, 'denom_coins' => 3]))->assertRedirect();
    $posted = app(DistributionService::class)->postSalesSettlement(SalesSettlement::latest('id')->firstOrFail());
    expect($posted['success'])->toBeTrue($posted['message'] ?? '');

    $this->actingAs(domesticReportViewer())->get(route('reports.commercial-domestic-sales.index'))
        ->assertSuccessful()->assertViewHas('rows', fn ($rows) => $rows->isEmpty());

    $this->actingAs(User::factory()->create())->get(route('reports.commercial-domestic-sales.index'))->assertForbidden();

    $otherCompanyUser = domesticReportViewer(['supplier_id' => Supplier::factory()->create()->id]);
    $this->actingAs($otherCompanyUser)->get(route('reports.commercial-domestic-sales.index', ['filter' => ['supplier_id' => $fx['issue']->supplier_id]]))
        ->assertForbidden();
});
