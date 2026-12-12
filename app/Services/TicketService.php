<?php

namespace App\Services;

use App\Enums\TicketStatus;
use App\Enums\TicketType;
use App\Models\Customer;
use App\Models\Employee;
use App\Models\LedgerRegister;
use App\Models\Product;
use App\Models\Ticket;
use App\Models\TicketItem;
use App\Models\User;
use App\Notifications\TicketSubmitted;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;

use function Illuminate\Support\defer;

class TicketService
{
    public function __construct(private ProductPricingService $pricing, private CustomerCodeGenerator $customerCodes) {}

    /**
     * @param  array<string, mixed>  $data  validated TicketRequest payload
     */
    public function create(User $user, array $data): Ticket
    {
        return DB::transaction(function () use ($user, $data) {
            $type = TicketType::from($data['type']);

            $ticket = Ticket::create([
                'title' => $data['title'],
                'type' => $type,
                'status' => TicketStatus::Pending,
                'description' => $data['description'] ?? null,
                'supplier_id' => $this->resolveSupplierId($user, $type, $data),
                'created_by' => $user->id,
            ]);

            $ticket->update(['ticket_number' => 'TKT-'.str_pad((string) $ticket->id, 6, '0', STR_PAD_LEFT)]);

            $this->syncItems($ticket, $data, $user);
            $this->record($ticket, $user, 'created', null, TicketStatus::Pending, $data['description'] ?? null);

            // Mailing happens after the response is sent, so submitting never waits for the mail server.
            DB::afterCommit(fn () => defer(fn () => $this->notifyApprovers($ticket)));

            return $ticket;
        });
    }

    /**
     * Mail every active approver who may see this ticket. A mail problem must never lose the ticket.
     */
    private function notifyApprovers(Ticket $ticket): void
    {
        try {
            $approvers = User::query()
                ->whereNotNull('email')
                ->where(fn ($q) => $q->whereNull('is_active')->orWhere('is_active', '!=', 'No'))
                ->get()
                ->filter(fn (User $user) => $user->can('ticket-approve') && $ticket->canBeSeenBy($user));

            Notification::send($approvers, new TicketSubmitted($ticket));
        } catch (\Throwable $e) {
            Log::warning('Could not mail ticket approvers', ['ticket' => $ticket->ticket_number, 'error' => $e->getMessage()]);
        }
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(Ticket $ticket, User $user, array $data): Ticket
    {
        return DB::transaction(function () use ($ticket, $user, $data) {
            $ticket = Ticket::query()->lockForUpdate()->findOrFail($ticket->id);
            $this->guardPending($ticket);

            $ticket->update([
                'title' => $data['title'],
                'description' => $data['description'] ?? null,
                'supplier_id' => $this->resolveSupplierId($user, $ticket->type, $data) ?? $ticket->supplier_id,
            ]);

            $keptCode = $ticket->items()->first()?->payload ?? [];
            $ticket->items()->delete();
            $this->syncItems($ticket, $data, $user, $keptCode);
            $this->record($ticket, $user, 'updated', TicketStatus::Pending, TicketStatus::Pending);

            return $ticket;
        });
    }

    /**
     * Delete a waiting ticket. Locked and re-checked, so an approval that commits first keeps its trail.
     *
     * @throws ValidationException when the ticket is no longer pending
     */
    public function delete(Ticket $ticket): void
    {
        DB::transaction(function () use ($ticket) {
            $ticket = Ticket::query()->lockForUpdate()->findOrFail($ticket->id);
            $this->guardPending($ticket);

            $ticket->delete();
        });
    }

    /**
     * Apply the requested change to the live data and close the ticket.
     *
     * @throws ValidationException when the ticket is no longer pending or the change clashes with current data
     */
    public function approve(Ticket $ticket, User $admin, ?string $remarks = null): Ticket
    {
        return DB::transaction(function () use ($ticket, $admin, $remarks) {
            $ticket = Ticket::query()->lockForUpdate()->findOrFail($ticket->id);
            $this->guardPending($ticket);

            $ticket->load('items');

            foreach ($ticket->items as $item) {
                match ($ticket->type) {
                    TicketType::PriceUpdate => $this->applyPriceUpdate($item, $admin),
                    TicketType::NewSku => $this->applyNewSku($item),
                    TicketType::ReactivateSku => $this->applyStatusChange($item),
                    TicketType::StockAdjustment => $postedAdjustment = $this->applyStockAdjustment($item) ?? '',
                    TicketType::LedgerEntry => $created = $this->applyLedgerEntry($item),
                    TicketType::ClaimEntry => $created = $this->applyClaimEntry($item),
                    TicketType::NewCustomer => $created = $this->applyNewCustomer($item),
                    TicketType::BalanceTransfer => $created = $this->applyBalanceTransfer($item, $admin, $ticket),
                    TicketType::GoodsReturn => $created = $this->applyGoodsReturn($item, $admin, $ticket),
                };
            }

            if (isset($created)) {
                $remarks = trim(($remarks ? $remarks.' — ' : '').$created);
            }

            if (isset($postedAdjustment)) {
                $remarks = trim(($remarks ? $remarks.' — ' : '').($postedAdjustment === '' ? 'Selling costs updated.' : "Stock adjustment {$postedAdjustment} created and posted."));
            }

            $this->close($ticket, $admin, TicketStatus::Approved, $remarks);

            return $ticket;
        });
    }

    /**
     * @throws ValidationException when the ticket is no longer pending
     */
    public function reject(Ticket $ticket, User $admin, string $remarks): Ticket
    {
        return DB::transaction(function () use ($ticket, $admin, $remarks) {
            $ticket = Ticket::query()->lockForUpdate()->findOrFail($ticket->id);
            $this->guardPending($ticket);

            $this->close($ticket, $admin, TicketStatus::Rejected, $remarks);

            return $ticket;
        });
    }

    /**
     * Company users raise tickets for their own supplier; for admins it follows the data they picked.
     *
     * @param  array<string, mixed>  $data
     */
    private function resolveSupplierId(User $user, TicketType $type, array $data): ?int
    {
        if (! $user->isTicketAdmin() && $user->supplier_id) {
            return (int) $user->supplier_id;
        }

        if ($type === TicketType::NewSku) {
            return isset($data['sku']['supplier_id']) ? (int) $data['sku']['supplier_id'] : null;
        }

        if ($type === TicketType::StockAdjustment) {
            return (int) $data['supplier_id'];
        }

        if (in_array($type, [TicketType::LedgerEntry, TicketType::ClaimEntry], true)) {
            return (int) $data['data']['supplier_id'];
        }

        if ($type === TicketType::NewCustomer) {
            return $user->supplier_id ? (int) $user->supplier_id : null;
        }

        if ($type === TicketType::BalanceTransfer) {
            return Employee::whereKey($data['transfer']['from_employee_id'])->value('supplier_id');
        }

        if ($type === TicketType::GoodsReturn) {
            return Employee::whereKey($data['goods_return']['employee_id'])->value('supplier_id');
        }

        $productId = $data['items'][0]['product_id'] ?? null;

        return $productId ? Product::whereKey($productId)->value('supplier_id') : null;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function syncItems(Ticket $ticket, array $data, User $user, array $keptCustomer = []): void
    {
        match ($ticket->type) {
            TicketType::NewSku => $ticket->items()->create([
                'payload' => $data['sku'],
                'remarks' => $data['sku']['remarks'] ?? null,
            ]),
            TicketType::StockAdjustment => $ticket->items()->create(['payload' => $this->adjustmentPayload($data)]),
            TicketType::NewCustomer => $ticket->items()->create(['payload' => $this->customerPayload($ticket, $user, $data['data'], $keptCustomer)]),
            TicketType::LedgerEntry, TicketType::ClaimEntry => $ticket->items()->create(['payload' => TicketEntryForms::normalize($ticket->type, $data['data'])]),
            TicketType::BalanceTransfer => $ticket->items()->create(['payload' => $this->transferPayload($data['transfer'])]),
            TicketType::GoodsReturn => $ticket->items()->create(['payload' => $this->goodsReturnPayload($data['goods_return'], $user)]),
            TicketType::PriceUpdate => collect($data['items'])->each(fn (array $row) => $this->createPriceItem($ticket, $row)),
            TicketType::ReactivateSku => collect($data['items'])->each(function (array $row) use ($ticket) {
                $product = Product::findOrFail($row['product_id']);
                $ticket->items()->create([
                    'product_id' => $product->id,
                    'old_is_active' => $product->is_active,
                    'new_is_active' => (bool) $row['new_is_active'],
                    'remarks' => $row['remarks'] ?? null,
                ]);
            }),
        };
    }

    /**
     * What the ticket asks to move, with the names and the balance as they were when it was raised,
     * so the ticket still reads correctly if a name or the balance changes later.
     *
     * @param  array<string, mixed>  $transfer
     * @return array<string, mixed>
     */
    private function transferPayload(array $transfer): array
    {
        $full = filter_var($transfer['full'] ?? false, FILTER_VALIDATE_BOOLEAN);
        $customer = Customer::findOrFail($transfer['customer_id']);
        $employees = Employee::whereIn('id', [$transfer['from_employee_id'], $transfer['to_employee_id']])->pluck('name', 'id');

        return [
            'customer_id' => (int) $customer->id,
            'customer_code' => $customer->customer_code,
            'customer_name' => $customer->customer_name,
            'from_employee_id' => (int) $transfer['from_employee_id'],
            'from_employee_name' => $employees[$transfer['from_employee_id']] ?? null,
            'to_employee_id' => (int) $transfer['to_employee_id'],
            'to_employee_name' => $employees[$transfer['to_employee_id']] ?? null,
            'full' => $full,
            'amount' => $full ? null : round((float) $transfer['amount'], 2),
            'reason' => trim((string) $transfer['reason']),
            'balance_at_submit' => app(CustomerBalanceTransferService::class)->balance((int) $customer->id, (int) $transfer['from_employee_id']),
        ];
    }

    /**
     * The goods return as asked, with the names, the rates and the shop's balance at that moment, so the ticket
     * still reads correctly later. Costs are not stored: they are read again from stock when it is approved.
     *
     * @param  array<string, mixed>  $goods
     * @return array<string, mixed>
     */
    private function goodsReturnPayload(array $goods, User $user): array
    {
        $checked = app(GoodsReturnService::class)->check($goods, $user);
        $products = Product::whereIn('id', collect($checked['lines'])->pluck('product_id'))->get(['id', 'product_code', 'product_name'])->keyBy('id');
        $batches = DB::table('stock_batches')->whereIn('id', collect($checked['lines'])->pluck('stock_batch_id'))->pluck('batch_code', 'id');
        $customer = Customer::findOrFail($checked['customer_id']);

        return [
            'adjustment_date' => $checked['adjustment_date'],
            'warehouse_id' => (int) $checked['warehouse_id'],
            'warehouse_name' => DB::table('warehouses')->where('id', $checked['warehouse_id'])->value('warehouse_name'),
            'customer_id' => (int) $customer->id,
            'customer_code' => $customer->customer_code,
            'customer_name' => $customer->customer_name,
            'employee_id' => (int) $checked['employee_id'],
            'employee_name' => Employee::whereKey($checked['employee_id'])->value('name'),
            'reason' => trim((string) $checked['reason']),
            'notes' => $checked['notes'] ?? null,
            'items' => collect($checked['lines'])->map(fn (array $line) => [
                'product_id' => $line['product_id'],
                'product_code' => $products[$line['product_id']]->product_code ?? null,
                'product_name' => $products[$line['product_id']]->product_name ?? null,
                'stock_batch_id' => $line['stock_batch_id'],
                'batch_code' => $batches[$line['stock_batch_id']] ?? null,
                'quantity' => (float) $line['adjustment_quantity'],
                'rate' => (float) $line['sale_rate'],
                'value' => round((float) $line['adjustment_quantity'] * (float) $line['sale_rate'], 2),
            ])->values()->all(),
            'sale_value' => $checked['sale_value'],
            'balance_at_submit' => app(CustomerBalanceTransferService::class)->balance((int) $customer->id, (int) $checked['employee_id']),
        ];
    }

    /**
     * Creates the goods return adjustment and posts it now, checked against the stock and the balance of this moment.
     *
     * @throws ValidationException when the goods are now worth more than the shop owes, or posting fails
     */
    private function applyGoodsReturn(TicketItem $item, User $admin, Ticket $ticket): string
    {
        $data = $item->payload;

        $adjustment = app(GoodsReturnService::class)->draft([
            'adjustment_date' => $data['adjustment_date'],
            'warehouse_id' => $data['warehouse_id'],
            'customer_id' => $data['customer_id'],
            'employee_id' => $data['employee_id'],
            'reason' => $data['reason'],
            'notes' => trim(($data['notes'] ? $data['notes'].' — ' : '')."From ticket {$ticket->ticket_number}"),
            'items' => collect($data['items'])->map(fn (array $line) => Arr::only($line, ['product_id', 'stock_batch_id', 'quantity', 'rate']))->all(),
        ], $admin);

        $result = app(StockAdjustmentService::class)->postAdjustment($adjustment);

        if (! $result['success']) {
            throw ValidationException::withMessages(['goods_return' => $result['message']]);
        }

        $item->update(['payload' => $data + ['stock_adjustment_id' => $adjustment->id, 'stock_adjustment_number' => $adjustment->adjustment_number]]);

        return "Goods return {$adjustment->adjustment_number} created and posted: Rs ".number_format((float) $adjustment->sale_value, 2)." credited to {$data['customer_name']} on {$data['employee_name']}'s account.";
    }

    /**
     * Moves the balance now, checked against the balance of this moment, and links the transfer to the ticket.
     */
    private function applyBalanceTransfer(TicketItem $item, User $admin, Ticket $ticket): string
    {
        $data = $item->payload;

        $transfer = app(CustomerBalanceTransferService::class)->transfer(
            (int) $data['customer_id'], (int) $data['from_employee_id'], (int) $data['to_employee_id'],
            ! empty($data['full']) ? null : (float) $data['amount'], (string) $data['reason'], $admin, $ticket,
        );

        $item->update(['payload' => $data + ['transfer_id' => $transfer->id, 'transfer_number' => $transfer->transfer_number, 'moved_amount' => (float) $transfer->amount]]);

        return "Transfer {$transfer->transfer_number} done: Rs ".number_format((float) $transfer->amount, 2)." from {$transfer->fromEmployee->name} to {$transfer->toEmployee->name}.";
    }

    /**
     * Company users never choose the customer code: the system makes one from their company (an edit keeps it).
     * Admins type it themselves.
     *
     * @param  array<string, mixed>  $data
     * @param  array<string, mixed>  $kept  payload of the item being replaced on an edit
     * @return array<string, mixed>
     */
    private function customerPayload(Ticket $ticket, User $user, array $data, array $kept): array
    {
        $payload = TicketEntryForms::normalize(TicketType::NewCustomer, $data);

        if ($user->isTicketAdmin()) {
            return $payload;
        }

        $payload['customer_code'] = $kept['customer_code'] ?? $this->customerCodes->next($ticket->supplier_id);
        $payload['code_generated'] = $kept['code_generated'] ?? true;

        return $payload;
    }

    /**
     * An approver may replace the code (for instance the system's suggestion) while the ticket is pending.
     *
     * @throws ValidationException when the ticket is closed or the code is already in use
     */
    public function changeCustomerCode(Ticket $ticket, User $approver, string $code): Ticket
    {
        return DB::transaction(function () use ($ticket, $approver, $code) {
            $ticket = Ticket::query()->lockForUpdate()->findOrFail($ticket->id);
            $this->guardPending($ticket);
            abort_unless($ticket->type === TicketType::NewCustomer, 404);

            $item = $ticket->items()->firstOrFail();
            $code = strtoupper(trim($code));

            if ($this->customerCodeInUse($code, $item->id)) {
                throw ValidationException::withMessages(['customer_code' => "Customer code {$code}, or its number with another letter, is already used by a customer or another waiting ticket."]);
            }

            $old = $item->payload['customer_code'] ?? null;
            $item->update(['payload' => ['customer_code' => $code, 'code_generated' => false] + $item->payload]);
            $this->record($ticket, $approver, 'updated', TicketStatus::Pending, TicketStatus::Pending, "Customer code changed from {$old} to {$code}.");

            return $ticket;
        });
    }

    /**
     * Whether no customer (deleted ones included) and no other waiting ticket uses the code; the ticket being edited is ignored.
     */
    public function customerCodeAvailable(string $code, ?Ticket $except = null): bool
    {
        $code = strtoupper(trim($code));

        return $code !== '' && ! $this->customerCodeInUse($code, null, $except?->id);
    }

    /**
     * A code is in use when a customer (deleted ones too) or another waiting ticket has it, or has its number under another letter.
     */
    private function customerCodeInUse(string $code, ?int $exceptItemId = null, ?int $exceptTicketId = null): bool
    {
        return $this->customerCodes->usedByCustomer($code)
            || TicketItem::query()
                ->when($exceptItemId, fn ($q) => $q->whereKeyNot($exceptItemId))
                ->when($exceptTicketId, fn ($q) => $q->where('ticket_id', '!=', $exceptTicketId))
                ->whereHas('ticket', fn ($q) => $q->where('type', TicketType::NewCustomer)->where('status', TicketStatus::Pending))
                ->get()->contains(fn (TicketItem $other) => $this->customerCodes->clashes($code, $other->payload['customer_code'] ?? null));
    }

    /**
     * @param  array<string, mixed>  $row
     */
    private function createPriceItem(Ticket $ticket, array $row): void
    {
        $product = Product::findOrFail($row['product_id']);
        $allBatches = ($row['batch_scope'] ?? 'all') === 'all';

        $attributes = [
            'product_id' => $product->id,
            'apply_to_all_batches' => $allBatches,
            'batch_ids' => $allBatches ? null : array_map('intval', $row['batch_ids']),
            'remarks' => $row['remarks'] ?? null,
        ];

        foreach (array_keys(TicketItem::PRICE_FIELDS) as $field) {
            $new = $row[$field] ?? null;
            $attributes['old_'.$field] = $product->{$field};
            $attributes['new_'.$field] = ($new === null || $new === '') ? null : $new;
        }

        $ticket->items()->create($attributes);
    }

    private function applyPriceUpdate(TicketItem $item, User $admin): void
    {
        $product = Product::query()->lockForUpdate()->find($item->product_id);

        if (! $product) {
            throw ValidationException::withMessages(['ticket' => 'A product on this ticket no longer exists.']);
        }

        $this->guardPricesStillCurrent($product, $item);

        if ($item->new_unit_sell_price !== null) {
            $this->applySellingPrice($product, $item, $admin);
        }

        foreach (['cost_price', 'expiry_price', 'reorder_level'] as $field) {
            $new = $item->{'new_'.$field};
            if ($new === null || (float) $new === (float) $product->{$field}) {
                continue;
            }

            $old = $product->{$field};
            $product->update([$field => $new]);

            if ($field !== 'reorder_level') {
                $this->pricing->logChange($product, $field, $old, $new, $admin->id, null, 'ticket', $item->ticket?->ticket_number);
            }
        }
    }

    /**
     * Same effect as editing the product's selling price: the product master price always changes
     * (new stock and every price lookup use it) and the price is pushed to the batches — all batches
     * with stock, or only the ones the ticket names.
     */
    /**
     * A price ticket asks to move a figure from what it was when raised. If the figure has been
     * changed since (another ticket, a product edit), approving would silently overwrite that change.
     *
     * @throws ValidationException when a figure the ticket changes no longer has the value it was raised against
     */
    private function guardPricesStillCurrent(Product $product, TicketItem $item): void
    {
        foreach (TicketItem::PRICE_FIELDS as $field => $label) {
            if ($item->{'new_'.$field} === null || $item->{'old_'.$field} === null || abs((float) $product->{$field} - (float) $item->{'old_'.$field}) < 0.005) {
                continue;
            }

            throw ValidationException::withMessages(['ticket' => sprintf(
                '%s: %s was %s when this ticket was raised but is now %s. Edit the ticket to confirm the new figure before approving.',
                $product->product_name,
                mb_strtolower($label),
                number_format((float) $item->{'old_'.$field}, 2, '.', ''),
                number_format((float) $product->{$field}, 2, '.', '')
            )]);
        }
    }

    private function applySellingPrice(Product $product, TicketItem $item, User $admin): void
    {
        $new = $item->new_unit_sell_price;
        $old = $product->unit_sell_price;
        $priceChanged = (float) $new !== (float) $old;

        if ($item->apply_to_all_batches) {
            // Same behaviour as editing the product: nothing to do when the price is not actually changing.
            if (! $priceChanged) {
                return;
            }

            $product->update(['unit_sell_price' => $new]);
            $batchIds = $this->pricing->cascadeSellingPrice($product, $new);

            $this->pricing->logChange($product, 'selling_price', $old, $new, $admin->id, $batchIds, 'ticket', $item->ticket?->ticket_number);

            return;
        }

        if ($priceChanged) {
            $product->update(['unit_sell_price' => $new]);
        }

        // Only batches whose price actually moves are changed, and each is logged at its own old price.
        $batchesByOldPrice = DB::table('stock_batches')
            ->whereIn('id', collect($item->batch_ids)->map(fn ($id) => (int) $id))
            ->where('is_promotional', false)
            ->get(['id', 'selling_price'])
            ->reject(fn ($batch) => abs((float) $batch->selling_price - (float) $new) < 0.005)
            ->groupBy(fn ($batch) => number_format((float) $batch->selling_price, 2, '.', ''));

        foreach ($batchesByOldPrice as $oldBatchPrice => $batches) {
            $batchIds = $this->pricing->cascadeSellingPrice($product, $new, $batches->pluck('id')->values());
            $this->pricing->logChange($product, 'selling_price', $oldBatchPrice, $new, $admin->id, $batchIds, 'ticket', $item->ticket?->ticket_number);
        }
    }

    /**
     * Creates the supplier ledger register line only — it is not posted — and refreshes the running balances,
     * exactly like the Ledger Register screen does.
     */
    private function applyLedgerEntry(TicketItem $item): string
    {
        $data = TicketEntryForms::normalize(TicketType::LedgerEntry, $item->payload);

        $entry = DB::transaction(function () use ($data) {
            $entry = LedgerRegister::create($data);
            LedgerRegister::recalculateBalances((int) $data['supplier_id']);

            return $entry;
        });

        $item->update(['payload' => $item->payload + ['created_id' => $entry->id]]);

        return "Ledger register entry #{$entry->id} created (not posted).";
    }

    /**
     * Creates the claim register line with the default accounts, like the Claim Register screen; it is not posted.
     */
    private function applyClaimEntry(TicketItem $item): string
    {
        $service = app(ClaimRegisterService::class);
        $result = $service->createClaim($service->withDefaultAccounts(TicketEntryForms::normalize(TicketType::ClaimEntry, $item->payload)));

        if (! $result['success']) {
            throw ValidationException::withMessages(['ticket' => $result['message']]);
        }

        $item->update(['payload' => $item->payload + ['created_id' => $result['data']->id]]);

        return "Claim register entry {$result['data']->reference_number} created (not posted).";
    }

    private function applyNewCustomer(TicketItem $item): string
    {
        $data = TicketEntryForms::normalize(TicketType::NewCustomer, $item->payload);

        // A system-made code that someone else used in the meantime is simply replaced by the next free one.
        if (! empty($data['code_generated']) && $this->customerCodes->usedByCustomer($data['customer_code'])) {
            $data['customer_code'] = $this->customerCodes->next($item->ticket?->supplier_id);
            $item->update(['payload' => ['customer_code' => $data['customer_code']] + $item->payload]);
        }

        $taken = $this->customerCodes->usedByCustomer($data['customer_code'])
            || (($data['email'] ?? null) && Customer::query()->where('email', $data['email'])->exists());

        if ($taken) {
            throw ValidationException::withMessages(['ticket' => "A customer with code '{$data['customer_code']}' (or its number with another letter) or that e-mail already exists, so this ticket cannot be approved."]);
        }

        // Blank optional fields fall back to the column defaults (payment terms, country, … are NOT NULL).
        $customer = Customer::create(array_filter(Arr::except($data, 'code_generated'), fn ($value) => $value !== null && $value !== ''));
        $item->update(['payload' => $item->payload + ['created_id' => $customer->id]]);

        return "Customer {$customer->customer_code} created.";
    }

    /**
     * Header and lines of a stock adjustment request. System quantities are taken from the live
     * stock at the moment the ticket is raised, never from the browser.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function adjustmentPayload(array $data): array
    {
        return [
            'adjustment_date' => $data['adjustment_date'],
            'supplier_id' => (int) $data['supplier_id'],
            'warehouse_id' => (int) $data['warehouse_id'],
            'adjustment_type' => $data['adjustment_type'],
            'reason' => $data['reason'],
            'notes' => $data['notes'] ?? null,
            'items' => $this->adjustmentLines((int) $data['warehouse_id'], $data['items'])->all(),
        ];
    }

    /**
     * The unit cost the batch is carried at in the warehouse, which every ticket line is valued at.
     */
    public static function batchCost(int $stockBatchId, int $warehouseId): float
    {
        return (float) DB::table('current_stock_by_batch')
            ->where('stock_batch_id', $stockBatchId)->where('warehouse_id', $warehouseId)->value('unit_cost');
    }

    /**
     * The waiting stock adjustment ticket that already counts this batch, if any. Two waiting
     * counts of one batch cannot both be right, and approving the older one last would undo the newer.
     */
    public static function pendingTicketForBatch(int $stockBatchId, ?int $ignoreTicketId = null): ?int
    {
        return Ticket::query()
            ->where('type', TicketType::StockAdjustment)
            ->where('status', TicketStatus::Pending)
            ->when($ignoreTicketId, fn ($query) => $query->whereKeyNot($ignoreTicketId))
            ->with('items')
            ->orderBy('id')
            ->get()
            ->first(fn (Ticket $ticket) => $ticket->items->contains(
                fn (TicketItem $item) => collect($item->payload['items'] ?? [])->contains(fn (array $line) => (int) $line['stock_batch_id'] === $stockBatchId)
            ))?->id;
    }

    /**
     * Whether a line's selling cost would change anything (blank = leave unchanged). For "All batches"
     * that is the product price or any stocked batch, not just the batch on the line.
     */
    public static function sellingPriceChanged(int $stockBatchId, mixed $sellingPrice, string $scope = 'batch'): bool
    {
        if ($sellingPrice === null || $sellingPrice === '') {
            return false;
        }

        $differs = fn (mixed $current) => abs((float) $sellingPrice - (float) $current) > 0.004;

        if ($differs(DB::table('stock_batches')->where('id', $stockBatchId)->value('selling_price'))) {
            return true;
        }

        if ($scope !== 'all') {
            return false;
        }

        $product = Product::query()->find(DB::table('stock_batches')->where('id', $stockBatchId)->value('product_id'));

        return $product !== null && ($differs($product->unit_sell_price) || DB::table('stock_batches')
            ->whereIn('id', app(ProductPricingService::class)->batchIdsWithStock($product))
            ->where('is_promotional', false)
            ->pluck('selling_price')
            ->contains($differs));
    }

    /**
     * @param  array<int, array<string, mixed>>  $lines
     * @return Collection<int, array<string, mixed>>
     */
    private function adjustmentLines(int $warehouseId, array $lines): Collection
    {
        return collect($lines)->map(function (array $line) use ($warehouseId) {
            $onHand = (float) DB::table('current_stock_by_batch')
                ->where('stock_batch_id', $line['stock_batch_id'])->where('warehouse_id', $warehouseId)->sum('quantity_on_hand');

            $line['system_quantity'] = $onHand;
            $line['adjustment_quantity'] = (float) $line['actual_quantity'] - $onHand;
            // Tickets never change a batch's purchase cost: every line is valued at the cost the batch already carries.
            $line['unit_cost'] = self::batchCost((int) $line['stock_batch_id'], $warehouseId);
            $line['adjustment_value'] = $line['adjustment_quantity'] * $line['unit_cost'];
            $line['old_selling_price'] = (float) DB::table('stock_batches')->where('id', $line['stock_batch_id'])->value('selling_price');
            $line['selling_changed'] = self::sellingPriceChanged((int) $line['stock_batch_id'], $line['selling_price'] ?? null, $line['selling_scope'] ?? 'batch');

            return $line;
        })->values();
    }

    /**
     * Creates the draft stock adjustment and posts it with the very same service the
     * Stock Adjustments screen uses (stock movements, valuation layers, current stock, journal entry).
     * System quantities are refreshed first, so a count taken against old stock cannot post a wrong difference.
     *
     * @return string|null the posted adjustment number (null when only selling costs changed)
     */
    private function applyStockAdjustment(TicketItem $item): ?string
    {
        $payload = $item->payload;
        $service = app(StockAdjustmentService::class);

        $this->guardCountStillCurrent((int) $payload['warehouse_id'], $payload['items']);

        // A selling cost is applied only where the ticket asked for a change when it was raised. The form
        // pre-fills every line with the price of that moment, so comparing that figure with a price changed
        // since would otherwise set the batch back to the old price.
        $allLines = $this->adjustmentLines((int) $payload['warehouse_id'], $payload['items'])
            ->map(fn (array $line, int $index) => ['selling_changed' => $line['selling_changed'] && ($payload['items'][$index]['selling_changed'] ?? false)] + $line);

        // Selling cost changes go to the batch, its current-stock rows and live GRN lines, with a price log.
        foreach ($allLines->where('selling_changed', true) as $line) {
            $this->pricing->applyBatchSellingCost(
                Product::query()->findOrFail($line['product_id']),
                (int) $line['stock_batch_id'],
                $line['selling_price'],
                $line['selling_scope'] ?? 'batch',
                auth()->id(),
                'stock_adjustment',
                $item->ticket?->ticket_number
            );
        }

        $lines = $allLines
            ->reject(fn (array $line) => abs($line['adjustment_quantity']) < 0.0005)
            ->map(fn (array $line) => Arr::except($line, ['selling_price', 'selling_scope', 'old_selling_price', 'selling_changed']))
            ->values();

        if ($lines->isEmpty() && $allLines->contains('selling_changed', true)) {
            $item->update(['payload' => $payload + ['stock_adjustment_id' => null, 'stock_adjustment_number' => null]]);

            return null;
        }

        if ($lines->isEmpty()) {
            throw ValidationException::withMessages(['ticket' => 'Stock has moved since the count: the counted quantities now match the system, so there is nothing left to adjust.']);
        }

        $created = $service->createAdjustment(Arr::except($payload, 'items') + ['items' => $lines->all()]);

        if (! $created['success']) {
            throw ValidationException::withMessages(['ticket' => $created['message']]);
        }

        $adjustment = $created['data'];
        $posted = $service->postAdjustment($adjustment);

        if (! $posted['success']) {
            throw ValidationException::withMessages(['ticket' => $posted['message']]);
        }

        // The ticket keeps the figures that were posted, so its page always agrees with the adjustment.
        $item->update(['payload' => ['items' => $allLines->all(), 'stock_adjustment_id' => $adjustment->id, 'stock_adjustment_number' => $adjustment->adjustment_number] + $payload]);

        return $adjustment->adjustment_number;
    }

    /**
     * A count only says what a batch holds against the stock it was counted against. If the batch
     * has moved since (a sale, a receipt, another adjustment), posting "counted − now" would post a
     * difference nobody saw, so the ticket has to be recounted first. The batch rows stay locked
     * until the approval commits, so nothing moves them in between.
     *
     * @param  array<int, array<string, mixed>>  $lines
     *
     * @throws ValidationException when any line's batch no longer holds what it was counted against
     */
    private function guardCountStillCurrent(int $warehouseId, array $lines): void
    {
        $moved = collect($lines)->map(function (array $line) use ($warehouseId) {
            $onHand = (float) DB::table('current_stock_by_batch')
                ->where('stock_batch_id', $line['stock_batch_id'])->where('warehouse_id', $warehouseId)
                ->lockForUpdate()->get(['quantity_on_hand'])->sum('quantity_on_hand');

            if (abs($onHand - (float) $line['system_quantity']) < 0.0005) {
                return null;
            }

            return sprintf(
                'Batch %s was counted against %s but the system now holds %s.',
                DB::table('stock_batches')->where('id', $line['stock_batch_id'])->value('batch_code'),
                self::quantityLabel((float) $line['system_quantity']),
                self::quantityLabel($onHand)
            );
        })->filter();

        if ($moved->isNotEmpty()) {
            throw ValidationException::withMessages(['ticket' => $moved->implode(' ').' Edit the ticket to recount '.($moved->count() > 1 ? 'them' : 'it').' before approving.']);
        }
    }

    private static function quantityLabel(float $quantity): string
    {
        return rtrim(rtrim(number_format($quantity, 3, '.', ''), '0'), '.');
    }

    private function applyNewSku(TicketItem $item): void
    {
        // Blank optional fields fall back to the column defaults (several are NOT NULL).
        $payload = collect($item->payload)
            ->except('remarks')
            ->reject(fn ($value) => $value === null || $value === '')
            ->all();

        $taken = Product::withTrashed()
            ->where('product_code', $payload['product_code'])
            ->when(! empty($payload['barcode']), fn ($q) => $q->orWhere('barcode', $payload['barcode']))
            ->exists();

        if ($taken) {
            throw ValidationException::withMessages([
                'ticket' => "SKU code or barcode '{$payload['product_code']}' already exists, so this ticket cannot be approved.",
            ]);
        }

        $product = Product::create($payload + ['is_active' => true]);
        $item->update(['product_id' => $product->id]);
    }

    /**
     * Quantity of a product still in the system: warehouse stock plus what is on vans.
     *
     * @return array{warehouse: float, vans: float, total: float}
     */
    public static function stockInSystem(int $productId): array
    {
        $warehouse = (float) DB::table('current_stock_by_batch')->where('product_id', $productId)->sum('quantity_on_hand');
        $vans = (float) DB::table('van_stock_batches')->where('product_id', $productId)->sum('quantity_on_hand');

        return ['warehouse' => $warehouse, 'vans' => $vans, 'total' => $warehouse + $vans];
    }

    /**
     * A product may only be made inactive once none of it is left in the system.
     */
    public static function deactivationBlocker(Product $product): ?string
    {
        $stock = self::stockInSystem($product->id);

        if ($stock['total'] <= 0.0005) {
            return null;
        }

        $format = fn (float $quantity): string => rtrim(rtrim(number_format($quantity, 3, '.', ','), '0'), '.');

        return sprintf(
            '%s cannot be made Inactive while stock remains in the system (warehouses %s, vans %s). Bring the quantity to zero first.',
            $product->product_name, $format($stock['warehouse']), $format($stock['vans'])
        );
    }

    private function applyStatusChange(TicketItem $item): void
    {
        $product = Product::query()->lockForUpdate()->find($item->product_id);

        if (! $product) {
            throw ValidationException::withMessages(['ticket' => 'A product on this ticket no longer exists.']);
        }

        if (! $item->new_is_active && $product->is_active && ($blocker = self::deactivationBlocker($product))) {
            throw ValidationException::withMessages(['ticket' => $blocker]);
        }

        $product->update(['is_active' => $item->new_is_active]);
    }

    private function guardPending(Ticket $ticket): void
    {
        if (! $ticket->isPending()) {
            throw ValidationException::withMessages(['ticket' => 'This ticket has already been '.$ticket->status->value.'.']);
        }
    }

    private function close(Ticket $ticket, User $admin, TicketStatus $status, ?string $remarks): void
    {
        $ticket->update([
            'status' => $status,
            'reviewed_by' => $admin->id,
            'reviewed_at' => now(),
            'review_remarks' => $remarks,
        ]);

        $this->record($ticket, $admin, $status->value, TicketStatus::Pending, $status, $remarks);
    }

    private function record(Ticket $ticket, User $user, string $action, ?TicketStatus $from, ?TicketStatus $to, ?string $remarks = null): void
    {
        $ticket->histories()->create([
            'user_id' => $user->id,
            'action' => $action,
            'from_status' => $from?->value,
            'to_status' => $to?->value,
            'remarks' => $remarks,
        ]);
    }
}
